<?php

namespace memberpress\courses\drip_notifications;

if (!defined('ABSPATH')) {
    die('You are not allowed to call this page directly.');
}

use memberpress\courses\lib\EmailManager;
use memberpress\courses\helpers\Courses;
use memberpress\courses\helpers\Lessons;
use memberpress\courses\models\Course;
use memberpress\courses\models\Lesson;
use memberpress\courses\drip_notifications\emails\UserContentDrippedEmail;

/**
 * Scheduled scan that detects newly-available dripped content and emails
 * the affected learners (one email per newly-unlocked item).
 *
 * Delivery flows through the MemberPress Courses email pipeline
 * (EmailManager + BaseEmail), so the admin enable toggle, subject/body
 * editor and background email jobs all apply automatically.
 */
class DripScanner
{
    /**
     * Cron entry point.
     *
     * @return void
     */
    public static function run()
    {
        if (!self::email_enabled()) {
            return;
        }

        $baseline = (int) get_option(BASELINE_OPTION, 0);
        $now      = time();

        foreach (self::dripping_course_ids() as $course_id) {
            self::process_course((int) $course_id, $now, $baseline);
        }
    }

    /**
     * Whether the drip notification email is enabled in the admin.
     *
     * @return bool
     */
    private static function email_enabled()
    {
        try {
            $email = EmailManager::fetch(UserContentDrippedEmail::class);
        } catch (\Exception $e) {
            return false;
        }

        return $email->enabled();
    }

    /**
     * Find all published courses that have dripping enabled.
     *
     * @return int[]
     */
    private static function dripping_course_ids()
    {
        $query = new \WP_Query([
            'post_type'              => Course::$cpt,
            'post_status'            => 'publish',
            // phpcs:ignore WordPress.WP.PostsPerPage.posts_per_page_posts_per_page -- All dripping courses must be scanned; sites have a bounded, small number of courses.
            'posts_per_page'         => -1,
            'fields'                 => 'ids',
            'no_found_rows'          => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
            'meta_query'             => [
                [
                    'key'   => '_mpcs_course_dripping',
                    'value' => 'enabled',
                ],
            ],
        ]);

        return array_map('intval', $query->posts);
    }

    /**
     * Process a single course: every started user against every curriculum item.
     *
     * @param int $course_id The course ID.
     * @param int $now       Current timestamp.
     * @param int $baseline  Plugin activation timestamp.
     * @return void
     */
    private static function process_course($course_id, $now, $baseline)
    {
        $course = new Course($course_id);

        if (!($course instanceof Course) || (int) $course->ID <= 0) {
            return;
        }

        $user_ids = self::started_user_ids($course_id);

        if (empty($user_ids)) {
            return;
        }

        // Curriculum items (lessons, quizzes, assignments) in section order.
        $items = $course->lessons('objects');

        if (empty($items)) {
            return;
        }

        $per_section = (bool) apply_filters('mpcs_drip_notify_per_section', false, $course);

        foreach ($user_ids as $user_id) {
            $user_id = (int) $user_id;

            $user = get_userdata($user_id);
            if (!$user || empty($user->user_email)) {
                continue;
            }

            foreach ($items as $item) {
                self::process_item($course, $item, $user, $now, $baseline, $per_section);
            }
        }
    }

    /**
     * Evaluate a single (user, item) pair and send a notification if it just
     * became available.
     *
     * @param Course   $course      The course.
     * @param object   $item        The lesson/quiz/assignment object.
     * @param \WP_User $user        The recipient.
     * @param int      $now         Current timestamp.
     * @param int      $baseline    Plugin activation timestamp.
     * @param bool     $per_section Whether to collapse to one email per section.
     * @return void
     */
    private static function process_item($course, $item, $user, $now, $baseline, $per_section)
    {
        $content_id = (int) $item->ID;
        $user_id    = (int) $user->ID;

        if ($content_id <= 0) {
            return;
        }

        $available = DripDateCalculator::available_date($content_id, $user_id);

        // Not drip-scheduled (first item, disabled, or base date not ready).
        if (!($available instanceof \DateTimeImmutable)) {
            return;
        }

        $available_ts = $available->getTimestamp();

        // Still locked.
        if ($available_ts > $now) {
            return;
        }

        // Became available before the plugin was active: don't back-blast.
        if ($available_ts <= $baseline) {
            return;
        }

        // Already notified for this exact item.
        if (Ledger::exists($user_id, $content_id)) {
            return;
        }

        $lesson     = new Lesson($content_id);
        $section    = $lesson->section();
        $section_id = ($section && isset($section->id)) ? (int) $section->id : 0;

        // Per-section grouping: only one email per newly-unlocked section.
        if ($per_section && $section_id > 0 && Ledger::exists_for_section($user_id, $section_id)) {
            return;
        }

        // Respect role/user drip bypass (e.g. admins).
        if (DripDateCalculator::is_bypassed($course, $user_id, $content_id)) {
            return;
        }

        /**
         * Final gate before sending a drip notification.
         *
         * @param bool     $should_notify Whether to send. Default true.
         * @param \WP_User $user          The recipient.
         * @param int      $content_id    The content post ID.
         * @param Course   $course        The course.
         */
        $should_notify = (bool) apply_filters('mpcs_drip_should_notify', true, $user, $content_id, $course);

        if (!$should_notify) {
            return;
        }

        $sent = self::send($course, $lesson, $user, $available);

        if ($sent) {
            Ledger::record($user_id, $content_id, $section_id, $available);
        }
    }

    /**
     * Get the IDs of users who have started the given course.
     *
     * Course start is recorded as user meta `mpcs_course_started_{course_id}`
     * by MemberPress Courses, which is the natural drip audience.
     *
     * @param int $course_id The course ID.
     * @return int[]
     */
    private static function started_user_ids($course_id)
    {
        $meta_key = 'mpcs_course_started_' . $course_id;

        $ids = get_users([
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Targeted lookup of users who started a specific course.
            'meta_key' => $meta_key,
            'fields'   => 'ID',
            'number'   => -1,
        ]);

        return array_map('intval', $ids);
    }

    /**
     * Build params and send the drip notification email to a user.
     *
     * @param Course             $course    The course.
     * @param Lesson             $lesson    The lesson/quiz/assignment wrapper.
     * @param \WP_User           $user      The recipient.
     * @param \DateTimeImmutable $available When the item became available.
     * @return bool True if the email was dispatched.
     */
    private static function send($course, $lesson, $user, $available)
    {
        try {
            $email = EmailManager::fetch(UserContentDrippedEmail::class);
        } catch (\Exception $e) {
            return false;
        }

        if (!$email->enabled()) {
            return false;
        }

        $email->to = $user->user_email;

        $params = array_merge(
            Lessons::get_email_params($lesson),
            Courses::get_email_params($course, $user->ID),
            self::drip_params($course, $lesson, $available)
        );

        $email->send_if_enabled($params);

        return true;
    }

    /**
     * Build the custom drip merge-tag values for an item.
     *
     * @param Course             $course    The course.
     * @param Lesson             $lesson    The lesson/quiz/assignment wrapper.
     * @param \DateTimeImmutable $available When the item became available.
     * @return array<string, mixed>
     */
    private static function drip_params($course, $lesson, $available)
    {
        $post       = get_post($lesson->ID);
        $post_type  = $post ? $post->post_type : '';
        $type_label = self::item_type_label($post_type);

        $available_str = wp_date(
            get_option('date_format') . ', ' . get_option('time_format'),
            $available->getTimestamp(),
            $available->getTimezone()
        );

        // Values are escaped here because the email pipeline substitutes merge
        // tags without escaping (Utils::replace_vals uses a raw preg_replace).
        return [
            'drip_item_type'      => esc_html($type_label),
            'drip_item_name'      => esc_html(get_the_title($lesson->ID)),
            'drip_item_url'       => esc_url(get_permalink($lesson->ID)),
            'drip_available_date' => esc_html($available_str),
        ];
    }

    /**
     * Human-friendly label for a curriculum item post type.
     *
     * @param string $post_type The post type slug.
     * @return string
     */
    private static function item_type_label($post_type)
    {
        $pt_obj = get_post_type_object($post_type);

        if ($pt_obj && isset($pt_obj->labels->singular_name) && !empty($pt_obj->labels->singular_name)) {
            return $pt_obj->labels->singular_name;
        }

        $label = str_replace(['mpcs-', '-'], ['', ' '], (string) $post_type);

        return ucwords($label);
    }
}
