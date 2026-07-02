<?php

namespace memberpress\courses\drip_notifications;

if (!defined('ABSPATH')) {
    die('You are not allowed to call this page directly.');
}

use memberpress\courses\lib\Drip;
use memberpress\courses\lib\Drip\BaseDateFactory;
use memberpress\courses\lib\Drip\ItemInfoProviderFactory;
use memberpress\courses\models\Lesson;
use memberpress\courses\models\Course;

/**
 * Computes the exact unlock datetime for a dripped course item and user.
 *
 * MemberPress Courses' own Drip::get_content_available_date() returns false
 * once an item is available, so it cannot report the unlock time after the
 * fact. This mirrors that method's setup but always returns the calculated
 * date (even when it is in the past), which is what the scanner needs to
 * detect a freshly-unlocked item.
 */
class DripDateCalculator
{
    /**
     * Get the datetime an item became (or becomes) available for a user.
     *
     * @param int $content_id Post ID of the lesson, quiz, or assignment.
     * @param int $user_id    User ID to compute the schedule for.
     * @return \DateTimeImmutable|false The unlock datetime, or false if the
     *                                  item is not drip-scheduled (e.g. the
     *                                  first item, dripping disabled, or the
     *                                  base date cannot be resolved yet).
     */
    public static function available_date($content_id, $user_id)
    {
        $post = get_post($content_id);

        if (!($post instanceof \WP_Post)) {
            return false;
        }

        if (!in_array($post->post_type, Lesson::lesson_cpts(), true)) {
            return false;
        }

        $lesson = new Lesson($content_id);
        $course = $lesson->course();

        if (!($course instanceof Course)) {
            return false;
        }

        if (!isset($course->dripping) || 'enabled' !== (string) $course->dripping) {
            return false;
        }

        $frequency_type = isset($course->drip_frequency_type) ? $course->drip_frequency_type : '';
        $drip_type      = isset($course->drip_type) ? $course->drip_type : '';

        try {
            $date_calculator = BaseDateFactory::create($frequency_type);
            $info_provider   = ItemInfoProviderFactory::create($drip_type);
            $drip            = new Drip($course, $user_id, $date_calculator, $info_provider);
            $item_info       = $drip->get_item_info($post, $lesson);

            if (!is_array($item_info) || empty($item_info) || !isset($item_info['current_index'])) {
                return false;
            }

            // The first item in a course/section is never dripped.
            if (0 === (int) $item_info['current_index']) {
                return false;
            }

            $available_date = $drip->calculate_available_date($item_info);

            return ($available_date instanceof \DateTimeImmutable) ? $available_date : false;
        } catch (\Exception $ex) {
            // A thrown exception usually means the base date cannot be
            // resolved yet (e.g. "previous item completed" where the previous
            // item is still incomplete). Treat as not-yet-schedulable.
            return false;
        }
    }

    /**
     * Whether drip should be bypassed for this user/content (admins, etc.).
     *
     * @param Course $course     The course object.
     * @param int    $user_id    The user ID.
     * @param int    $content_id The content post ID.
     * @return bool
     */
    public static function is_bypassed($course, $user_id, $content_id)
    {
        $post = get_post($content_id);

        if (!($post instanceof \WP_Post)) {
            return false;
        }

        return Drip::is_drip_bypassed($course, $user_id, $post, $content_id);
    }
}
