<?php

namespace memberpress\courses\drip_notifications\emails;

if (!defined('ABSPATH')) {
    die('You are not allowed to call this page directly.');
}

use memberpress\courses\lib\BaseEmail;
use memberpress\courses\helpers\Courses;
use memberpress\courses\helpers\Lessons;
use memberpress\courses\drip_notifications as base;

/**
 * Email sent to a learner when dripped course content becomes available.
 *
 * Extends the MemberPress Courses BaseEmail so it gains a full admin UI
 * (enable toggle, subject/body editor, test send) and DB-backed storage
 * via the existing Courses email system.
 */
class UserContentDrippedEmail extends BaseEmail
{
    /**
     * @var string Unique email key used by the Courses EmailManager.
     */
    public $key = 'user_content_dripped_email';

    /**
     * Set the default title, description, subject, body and merge variables.
     *
     * @param array $args Optional constructor args (unused).
     * @return void
     */
    public function set_defaults($args = [])
    {
        $this->title       = esc_html__('New Content Available Notice', 'memberpress-courses-drip-notifications');
        $this->description = esc_html__('This email is sent to the user when a dripped lesson, section item, or quiz becomes available to them.', 'memberpress-courses-drip-notifications');
        $this->ui_order    = 0;

        $enabled = $use_template = $this->show_form = true;
        $subject = esc_html__('New content available: {$drip_item_name}', 'memberpress-courses-drip-notifications');
        $body    = $this->body_partial();

        $this->defaults  = compact('enabled', 'subject', 'body', 'use_template');

        $this->variables = array_unique(
            array_merge(
                Courses::get_email_vars($this),
                Lessons::get_email_vars($this),
                self::drip_email_vars()
            )
        );

        $this->test_vars = self::drip_test_vars();
    }

    /**
     * The custom drip-specific merge tags this email exposes.
     *
     * @return array<string, string> Tag name => description.
     */
    public static function drip_email_vars()
    {
        return [
            'drip_item_type'      => esc_html__('Type of dripped item (Lesson, Quiz, Assignment)', 'memberpress-courses-drip-notifications'),
            'drip_item_name'      => esc_html__('Name of the dripped item', 'memberpress-courses-drip-notifications'),
            'drip_item_url'       => esc_html__('URL to the dripped item', 'memberpress-courses-drip-notifications'),
            'drip_available_date' => esc_html__('Date/time the item became available (in the course drip timezone)', 'memberpress-courses-drip-notifications'),
        ];
    }

    /**
     * Sample values used when sending a test email from the admin.
     *
     * @return array<string, string>
     */
    public static function drip_test_vars()
    {
        return [
            'drip_item_type'      => esc_html__('Lesson', 'memberpress-courses-drip-notifications'),
            'drip_item_name'      => esc_html__('Getting Started', 'memberpress-courses-drip-notifications'),
            'drip_item_url'       => home_url('/courses/your-course/getting-started'),
            'drip_available_date' => esc_html__('September 24, 2024, 9:00 am', 'memberpress-courses-drip-notifications'),
        ];
    }

    /**
     * Resolve the views path so body_partial() finds our template.
     *
     * @return string
     */
    public function get_views_path()
    {
        return base\VIEWS_PATH . '/emails/';
    }
}
