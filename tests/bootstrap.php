<?php
/**
 * Standalone PHPUnit bootstrap for the Drip Notifications add-on.
 *
 * The plugin is tightly coupled to WordPress and to the MemberPress Courses
 * Drip engine. Rather than spin up the full WP integration test suite (which
 * needs a MySQL test DB + the wordpress-develop test library), this bootstrap
 * provides lightweight, controllable test doubles for the WordPress functions
 * and parent-plugin classes the units under test touch. The tests then exercise
 * THIS plugin's own decision logic in isolation.
 *
 * @package memberpress\courses\drip_notifications\tests
 */

namespace {
    error_reporting(E_ALL & ~E_DEPRECATED);

    define('ABSPATH', __DIR__ . '/');
    if (!defined('HOUR_IN_SECONDS')) {
        define('HOUR_IN_SECONDS', 3600);
    }
    if (!defined('MINUTE_IN_SECONDS')) {
        define('MINUTE_IN_SECONDS', 60);
    }

    // Plugin namespace constant referenced by DripScanner::run().
    define('memberpress\\courses\\drip_notifications\\BASELINE_OPTION', 'mpcs_drip_notifications_baseline');

    /**
     * Invoke a private/protected static method via reflection.
     *
     * @param string $class  Fully-qualified class name.
     * @param string $method Method name.
     * @param array  $args   Positional arguments.
     * @return mixed
     */
    function cc_invoke($class, $method, array $args = [])
    {
        $ref = new \ReflectionMethod($class, $method);
        $ref->setAccessible(true);
        return $ref->invokeArgs(null, $args);
    }

    /**
     * Reset all controllable global state between tests.
     */
    function cc_reset_globals()
    {
        $GLOBALS['__posts']              = [];
        $GLOBALS['__permalinks']         = [];
        $GLOBALS['__users']              = [];
        $GLOBALS['__post_type_objects']  = [];
        $GLOBALS['__options']            = [];
        $GLOBALS['__filters']            = [];
        $GLOBALS['__lessons']            = [];
        $GLOBALS['__courses']            = [];
        $GLOBALS['__sections']           = [];
        $GLOBALS['__lesson_cpts']        = ['mpcs-lesson', 'mpcs-quiz', 'mpcs-assignment'];
        $GLOBALS['__drip_item_info']     = ['current_index' => 1];
        $GLOBALS['__drip_available']     = null;
        $GLOBALS['__drip_throw']         = false;
        $GLOBALS['__drip_bypassed']      = false;
        $GLOBALS['__email_fetch_throw']  = false;
        $GLOBALS['__email_double']       = new CC_FakeEmail();
        $GLOBALS['__usermeta']           = [];
        $GLOBALS['wpdb']                 = new CC_FakeWpdb();
    }

    /** Minimal WP_Post double. */
    class WP_Post
    {
        public $ID;
        public $post_type;
        public $post_title;

        public function __construct($props = [])
        {
            foreach ($props as $k => $v) {
                $this->$k = $v;
            }
        }
    }

    /** Minimal WP_User double. */
    class WP_User
    {
        public $ID;
        public $user_email;

        public function __construct($props = [])
        {
            foreach ($props as $k => $v) {
                $this->$k = $v;
            }
        }
    }

    /** Email object double standing in for UserContentDrippedEmail. */
    class CC_FakeEmail
    {
        public $to;
        public $is_enabled = true;
        public $sent       = [];

        public function enabled()
        {
            return $this->is_enabled;
        }

        public function send_if_enabled($params, $content_type = 'html')
        {
            $this->sent[] = $params;
        }
    }

    /** $wpdb double that records queries and emulates prepare(). */
    class CC_FakeWpdb
    {
        public $prefix           = 'wp_';
        public $usermeta         = 'wp_usermeta';
        public $queries          = [];
        public $get_var_return   = null;
        public $get_var_callback = null;

        public function prepare($query, ...$args)
        {
            if (1 === count($args) && is_array($args[0])) {
                $args = $args[0];
            }

            $i = 0;

            return preg_replace_callback('/%[ds]/', function ($m) use (&$i, $args) {
                $val = $args[$i] ?? '';
                $i++;
                return '%d' === $m[0] ? (string) (int) $val : "'" . addslashes((string) $val) . "'";
            }, $query);
        }

        public function get_var($query)
        {
            $this->queries[] = $query;
            if (is_callable($this->get_var_callback)) {
                return call_user_func($this->get_var_callback, $query);
            }
            return $this->get_var_return;
        }

        public function get_col($query)
        {
            $this->queries[] = $query;
            return [];
        }

        public function query($query)
        {
            $this->queries[] = $query;
            return 1;
        }
    }

    // ---- WordPress function stubs -------------------------------------------

    function apply_filters($tag, $value)
    {
        $args = func_get_args();
        if (isset($GLOBALS['__filters'][$tag]) && is_callable($GLOBALS['__filters'][$tag])) {
            return call_user_func_array($GLOBALS['__filters'][$tag], array_slice($args, 1));
        }
        return $value;
    }

    function get_post($id)
    {
        if ($id instanceof \WP_Post) {
            return $id;
        }
        return $GLOBALS['__posts'][(int) $id] ?? null;
    }

    function get_userdata($id)
    {
        return $GLOBALS['__users'][(int) $id] ?? false;
    }

    function metadata_exists($meta_type, $object_id, $meta_key)
    {
        if ('user' !== $meta_type) {
            return false;
        }
        return isset($GLOBALS['__usermeta'][(int) $object_id][$meta_key]);
    }

    function add_user_meta($user_id, $meta_key, $meta_value, $unique = false)
    {
        $user_id = (int) $user_id;
        if ($unique && isset($GLOBALS['__usermeta'][$user_id][$meta_key])) {
            return false;
        }
        $GLOBALS['__usermeta'][$user_id][$meta_key] = $meta_value;
        return true;
    }

    function get_user_meta($user_id, $meta_key = '', $single = false)
    {
        $val = $GLOBALS['__usermeta'][(int) $user_id][$meta_key] ?? '';
        return $single ? $val : ('' === $val ? [] : [$val]);
    }

    function get_post_type_object($pt)
    {
        return $GLOBALS['__post_type_objects'][$pt] ?? null;
    }

    function get_the_title($id)
    {
        $p = $GLOBALS['__posts'][(int) $id] ?? null;
        return $p ? $p->post_title : '';
    }

    function get_permalink($id)
    {
        return $GLOBALS['__permalinks'][(int) $id] ?? ('https://example.test/?p=' . (int) $id);
    }

    function wp_date($format, $ts = null, $tz = null)
    {
        return gmdate('Y-m-d H:i', (int) $ts);
    }

    function get_option($key, $default = false)
    {
        return $GLOBALS['__options'][$key] ?? $default;
    }

    function esc_html($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    function esc_attr($s)
    {
        return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    }

    function esc_url($s)
    {
        return (string) $s;
    }

    function esc_html__($s, $domain = null)
    {
        return (string) $s;
    }

    function __($s, $domain = null)
    {
        return (string) $s;
    }
}

// ---- Parent-plugin class doubles --------------------------------------------

namespace memberpress\courses\models {

    class Lesson
    {
        public $ID;
        public $section_id;

        public function __construct($id = null)
        {
            $this->ID         = (int) $id;
            $cfg              = $GLOBALS['__lessons'][$this->ID] ?? [];
            $this->section_id = $cfg['section_id'] ?? 0;
        }

        public function section()
        {
            $cfg = $GLOBALS['__lessons'][$this->ID] ?? [];
            $sid = $cfg['section_id'] ?? 0;
            if (!$sid) {
                return false;
            }
            return Section::find($sid);
        }

        public function course()
        {
            $cfg = $GLOBALS['__lessons'][$this->ID] ?? [];
            $cid = $cfg['course_id'] ?? 0;
            if (!$cid) {
                return false;
            }
            return new Course($cid);
        }

        public static function lesson_cpts($with_classes = false)
        {
            return $GLOBALS['__lesson_cpts'];
        }
    }

    class Course
    {
        public $ID;

        public function __construct($id = null)
        {
            $this->ID = (int) $id;
            $cfg      = $GLOBALS['__courses'][$this->ID] ?? [];
            foreach ($cfg as $k => $v) {
                $this->$k = $v;
            }
        }

        public function lessons($type = 'objects', $cpts = [], $include_private = true, $include_draft = null)
        {
            return $GLOBALS['__course_items'][$this->ID] ?? [];
        }
    }

    class Section
    {
        public $id;
        public $title;

        public static function find($id)
        {
            $cfg = $GLOBALS['__sections'][(int) $id] ?? null;
            if (!$cfg) {
                return false;
            }
            $s        = new self();
            $s->id    = $cfg['id'] ?? (int) $id;
            $s->title = $cfg['title'] ?? '';
            return $s;
        }
    }
}

namespace memberpress\courses\lib {

    class Drip
    {
        public function __construct($course, $user_id, $base_date_calculator, $item_info_provider)
        {
        }

        public function get_item_info($current_post, $lesson)
        {
            return $GLOBALS['__drip_item_info'];
        }

        public function calculate_available_date($item_info)
        {
            if ($GLOBALS['__drip_throw']) {
                throw new \Exception('Drip base date is invalid.');
            }
            return $GLOBALS['__drip_available'];
        }

        public static function is_drip_bypassed($course, $user_id, $current_post, $content_id)
        {
            return (bool) $GLOBALS['__drip_bypassed'];
        }
    }

    class EmailManager
    {
        public static function fetch($class, $args = [], $etype = null)
        {
            if ($GLOBALS['__email_fetch_throw']) {
                throw new \Exception("Email wasn't found");
            }
            return $GLOBALS['__email_double'];
        }
    }
}

namespace memberpress\courses\lib\Drip {

    class BaseDateFactory
    {
        public static function create($frequency_type)
        {
            return new \stdClass();
        }
    }

    class ItemInfoProviderFactory
    {
        public static function create($drip_type)
        {
            return new \stdClass();
        }
    }
}

namespace memberpress\courses\helpers {

    class Courses
    {
        public static function get_email_params($course, $for_user = null)
        {
            return ['course_name' => 'Test Course', 'course_url' => 'https://example.test/course'];
        }

        public static function get_email_vars($email)
        {
            return [];
        }
    }

    class Lessons
    {
        public static function get_email_params($lesson, $record = null)
        {
            return ['lesson_name' => 'Test Lesson'];
        }

        public static function get_email_vars($email)
        {
            return [];
        }
    }
}

namespace {
    // Load the plugin classes under test.
    $base = dirname(__DIR__);
    require_once $base . '/app/Ledger.php';
    require_once $base . '/app/DripDateCalculator.php';
    require_once $base . '/app/DripScanner.php';

    cc_reset_globals();
}
