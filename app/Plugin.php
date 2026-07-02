<?php

namespace memberpress\courses\drip_notifications;

if (!defined('ABSPATH')) {
    die('You are not allowed to call this page directly.');
}

use memberpress\courses\drip_notifications\emails\UserContentDrippedEmail;

/**
 * Main controller for the Drip Notifications add-on.
 *
 * Registers the custom Courses email, the WP-Cron schedule and the scan
 * callback. Email delivery itself is handled by the MemberPress Courses
 * email pipeline (BaseEmail + EmailManager).
 */
class Plugin
{
    /**
     * @var Plugin|null Singleton instance.
     */
    private static $instance = null;

    /**
     * Get the singleton instance.
     *
     * @return Plugin
     */
    public static function instance()
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    /**
     * Register WordPress hooks.
     *
     * @return void
     */
    public function init()
    {
        add_action('mpcs_register_addon_emails', [$this, 'register_emails']);
        add_filter('mpcs_lesson_email_vars', [$this, 'register_email_vars'], 10, 2);

        add_filter('cron_schedules', [$this, 'add_cron_schedule']);
        add_action(CRON_HOOK, [DripScanner::class, 'run']);

        // Safety net: make sure the scan event exists even if the site was
        // updated without re-running the activation hook.
        add_action('init', [$this, 'maybe_schedule_event']);
    }

    /**
     * Register the drip-release email with the Courses EmailManager.
     *
     * @param \memberpress\courses\lib\EmailManager $manager The email registry.
     * @return void
     */
    public function register_emails($manager)
    {
        $manager->register_email('user_content_dripped_email', UserContentDrippedEmail::class);
    }

    /**
     * Advertise the custom drip merge tags in the admin email editor.
     *
     * @param array $vars  Existing lesson email variables.
     * @param mixed $email The email object requesting variables.
     * @return array
     */
    public function register_email_vars($vars, $email = null)
    {
        if (is_object($email) && isset($email->key) && 'user_content_dripped_email' === $email->key) {
            $vars = array_merge($vars, UserContentDrippedEmail::drip_email_vars());
        }

        return $vars;
    }

    /**
     * Add the custom (default daily) cron schedule.
     *
     * @param array $schedules Existing cron schedules.
     * @return array
     */
    public function add_cron_schedule($schedules)
    {
        $interval = (int) apply_filters('mpcs_drip_notifications_interval', DAY_IN_SECONDS);

        if ($interval < MINUTE_IN_SECONDS) {
            $interval = MINUTE_IN_SECONDS;
        }

        $schedules[CRON_SCHEDULE] = [
            'interval' => $interval,
            'display'  => __('MemberPress Courses Drip Notifications scan', 'memberpress-courses-drip-notifications'),
        ];

        return $schedules;
    }

    /**
     * Ensure the recurring scan event is scheduled.
     *
     * @return void
     */
    public function maybe_schedule_event()
    {
        if (!wp_next_scheduled(CRON_HOOK)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, CRON_SCHEDULE, CRON_HOOK);
        }
    }

    /**
     * Activation: set the baseline timestamp and schedule the recurring scan.
     *
     * Sent-notification dedupe is stored in user meta (see Ledger), so there is
     * no custom table to create.
     *
     * @return void
     */
    public static function activate()
    {
        // Baseline prevents emailing for content that was already available
        // before this plugin was activated.
        if (false === get_option(BASELINE_OPTION, false)) {
            update_option(BASELINE_OPTION, time());
        }

        if (!wp_next_scheduled(CRON_HOOK)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, CRON_SCHEDULE, CRON_HOOK);
        }
    }

    /**
     * Deactivation: clear the scheduled scan.
     *
     * @return void
     */
    public static function deactivate()
    {
        $timestamp = wp_next_scheduled(CRON_HOOK);

        if ($timestamp) {
            wp_unschedule_event($timestamp, CRON_HOOK);
        }

        wp_clear_scheduled_hook(CRON_HOOK);
    }
}
