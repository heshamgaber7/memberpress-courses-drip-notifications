<?php

/*
Plugin Name: MemberPress Courses - Drip Notifications
Plugin URI: https://memberpress.com/
Description: Sends an email to enrolled learners when a dripped course lesson, section item, or quiz becomes available.
Version: 1.0.0
Requires at least: 6.5
Requires PHP: 7.4
Requires Plugins: memberpress, memberpress-courses
Author: Hesham Gaber
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: memberpress-courses-drip-notifications
*/

namespace memberpress\courses\drip_notifications;

if (!defined('ABSPATH')) {
    die('You are not allowed to call this page directly.');
}

define(__NAMESPACE__ . '\VERSION', '1.0.0');
define(__NAMESPACE__ . '\PATH', __DIR__);
define(__NAMESPACE__ . '\APP_PATH', __DIR__ . '/app');
define(__NAMESPACE__ . '\VIEWS_PATH', __DIR__ . '/app/views');
define(__NAMESPACE__ . '\PLUGIN_SLUG', plugin_basename(__FILE__));
define(__NAMESPACE__ . '\CRON_HOOK', 'mpcs_drip_notifications_scan');
define(__NAMESPACE__ . '\CRON_SCHEDULE', 'mpcs_drip_notifications_daily');
define(__NAMESPACE__ . '\BASELINE_OPTION', 'mpcs_drip_notifications_baseline');

/**
 * Autoloader for this plugin's classes under the
 * memberpress\courses\drip_notifications namespace.
 *
 * Files live flat in /app and mirror the class short name
 * (e.g. DripScanner => app/DripScanner.php). Email classes live in
 * /app/emails to mirror the MemberPress Courses layout.
 *
 * @param string $class_name Fully-qualified class name being loaded.
 * @return void
 */
function autoloader($class_name)
{
    if (0 !== strpos($class_name, __NAMESPACE__ . '\\')) {
        return;
    }

    $relative   = substr($class_name, strlen(__NAMESPACE__ . '\\'));
    $short_name = $relative;
    $sub_dir    = '';

    if (false !== strpos($relative, '\\')) {
        $parts      = explode('\\', $relative);
        $short_name = array_pop($parts);
        $sub_dir    = '/' . implode('/', $parts);
    }

    $filepath = APP_PATH . $sub_dir . '/' . $short_name . '.php';

    if (file_exists($filepath)) {
        require_once $filepath;
    }
}

spl_autoload_register(__NAMESPACE__ . '\autoloader');

/**
 * Confirm the required parent plugins are active before booting.
 *
 * Both MemberPress and MemberPress Courses must be active; this add-on relies
 * on the Courses email pipeline and drip calculators.
 *
 * @return bool
 */
function dependencies_met()
{
    return class_exists('\MeprUtils')
        && class_exists('\memberpress\courses\lib\BaseEmail')
        && class_exists('\memberpress\courses\lib\Drip');
}

/**
 * Boot the add-on once all plugins are loaded.
 *
 * @return void
 */
function bootstrap()
{
    if (!dependencies_met()) {
        add_action('admin_notices', __NAMESPACE__ . '\missing_dependencies_notice');
        return;
    }

    Plugin::instance()->init();
}
add_action('plugins_loaded', __NAMESPACE__ . '\bootstrap', 20);

/**
 * Admin notice shown when MemberPress Courses is not active.
 *
 * @return void
 */
function missing_dependencies_notice()
{
    echo '<div class="notice notice-error"><p>';
    echo esc_html__(
        'MemberPress Courses - Drip Notifications requires both MemberPress and MemberPress Courses to be active.',
        'memberpress-courses-drip-notifications'
    );
    echo '</p></div>';
}

register_activation_hook(__FILE__, function () {
    require_once APP_PATH . '/Plugin.php';
    Plugin::activate();
});

register_deactivation_hook(__FILE__, function () {
    require_once APP_PATH . '/Plugin.php';
    Plugin::deactivate();
});
