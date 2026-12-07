<?php
// WordPress plugin files guard on ABSPATH; define before loading includes.
if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(__DIR__) . '/');
}

// Isolated checkout integration tests set this via putenv before the child process starts.
if (!defined('INTERSOCCER_TEST_LOAD_REAL_CHECKOUT')) {
    $load_real_checkout = getenv('INTERSOCCER_TEST_LOAD_REAL_CHECKOUT');
    if ($load_real_checkout !== false && $load_real_checkout !== '' && $load_real_checkout !== '0') {
        define('INTERSOCCER_TEST_LOAD_REAL_CHECKOUT', true);
    }
}

// WordPress constants used by some functions
if (!defined('OBJECT')) {
    define('OBJECT', 'OBJECT');
}

// Load Composer autoloader.
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/IntersoccerPvTestDateI18n.php';

/**
 * Locale used by determine_locale() in this harness.
 *
 * intersoccer_pv_test_determine_locale wins when it is a non-empty string.
 * Otherwise intersoccer_test_locale is used. The default is en_US.
 * PHPUnit loads this file before any test file, so later per-file stubs do not
 * replace it and file order cannot change the result.
 */
function intersoccer_pv_test_resolve_locale() {
    $override = $GLOBALS['intersoccer_pv_test_determine_locale'] ?? null;
    if (is_string($override) && $override !== '') {
        return $override;
    }

    $locale = $GLOBALS['intersoccer_test_locale'] ?? null;
    if (is_string($locale) && $locale !== '') {
        return $locale;
    }

    return 'en_US';
}

if (!function_exists('determine_locale')) {
    function determine_locale() {
        return intersoccer_pv_test_resolve_locale();
    }
}

if (!function_exists('get_locale')) {
    function get_locale() {
        $locale = $GLOBALS['intersoccer_test_locale'] ?? null;
        if (is_string($locale) && $locale !== '') {
            return $locale;
        }

        return 'en_US';
    }
}

// Shared meta store for tests (must include reset(); define before test files).
if (!class_exists('MockMetaData')) {
    class MockMetaData {
        public static $data = [];

        public static function reset(): void {
            self::$data = [];
        }
    }
}

// Lightweight filter mock to support apply_filters in tests
if (!class_exists('MockFilters')) {
    class MockFilters {
        public static $filters = [];

        public static function reset() {
            self::$filters = [];
        }
    }
}

if (!function_exists('apply_filters')) {
    function apply_filters($hook, $value) {
        $args = func_get_args();
        $hook = array_shift($args);
        $value = array_shift($args);

        if (class_exists('MockFilters') && isset(MockFilters::$filters[$hook]) && is_callable(MockFilters::$filters[$hook])) {
            array_unshift($args, $value);
            return call_user_func_array(MockFilters::$filters[$hook], $args);
        }

        return $value;
    }
}

if (!function_exists('add_filter')) {
    function add_filter($hook, $callback, $priority = 10, $accepted_args = 1) {
        if (class_exists('MockFilters')) {
            MockFilters::$filters[$hook] = $callback;
        }
        return true;
    }
}

if (!function_exists('wp_strip_all_tags')) {
    function wp_strip_all_tags($string, $remove_breaks = false) {
        $string = (string) $string;
        $string = preg_replace('@<(script|style)[^>]*?>.*?</\\1>@si', '', $string);
        $string = strip_tags($string);
        if ($remove_breaks) {
            $string = preg_replace('/[\r\n\t ]+/', ' ', $string);
        }
        return trim($string);
    }
}

if (!function_exists('sanitize_text_field')) {
    function sanitize_text_field($value) {
        if (is_array($value)) {
            return array_map('sanitize_text_field', $value);
        }
        return is_string($value) ? trim(wp_strip_all_tags($value)) : $value;
    }
}

if (!function_exists('sanitize_key')) {
    function sanitize_key($key) {
        $key = strtolower((string) $key);
        return preg_replace('/[^a-z0-9_\-]/', '', $key);
    }
}

// Preserve underscores so attribute keys like pa_course-day match WooCommerce meta (attribute_pa_course-day).
if (!function_exists('sanitize_title')) {
    function sanitize_title($title, $fallback_title = '', $context = 'save') {
        $title = strtolower((string) $title);
        $title = preg_replace('/[^a-z0-9_\-]+/', '-', $title);
        $title = trim($title, '-');
        if ($title === '' && $fallback_title !== '') {
            return $fallback_title;
        }
        return $title;
    }
}

if (!function_exists('esc_html')) {
    function esc_html($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('esc_attr')) {
    function esc_attr($text) {
        return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('__')) {
    function __($text, $domain = 'default') {
        $translation = $text;
        if (class_exists('MockFilters') && isset(MockFilters::$filters['gettext_' . $domain])) {
            return call_user_func(MockFilters::$filters['gettext_' . $domain], $translation, $text, $domain);
        }
        if (function_exists('translate')) {
            return translate($text, $domain);
        }
        return $translation;
    }
}

if (!function_exists('is_textdomain_loaded')) {
    function is_textdomain_loaded($domain) {
        global $intersoccer_pv_test_textdomain_loaded;
        return !empty($intersoccer_pv_test_textdomain_loaded[$domain])
            || !empty($GLOBALS['intersoccer_test_textdomain_loaded'][$domain]);
    }
}

if (!function_exists('unload_textdomain')) {
    function unload_textdomain($domain, $reloadable = false) {
        $GLOBALS['intersoccer_test_textdomain_unload_reloadable'][$domain] = (bool) $reloadable;
        unset($GLOBALS['intersoccer_test_textdomain_loaded'][$domain]);
        global $intersoccer_pv_test_textdomain_loaded;
        unset($intersoccer_pv_test_textdomain_loaded[$domain]);
    }
}

if (!function_exists('load_plugin_textdomain')) {
    function load_plugin_textdomain($domain, $deprecated, $path) {
        $GLOBALS['intersoccer_test_textdomain_loaded'][$domain] = [
            'path' => $path,
            'locale' => function_exists('determine_locale') ? determine_locale() : 'en_US',
            'via' => 'load_plugin_textdomain',
        ];
        return true;
    }
}

if (!function_exists('load_textdomain')) {
    function load_textdomain($domain, $mofile, $locale = null) {
        $GLOBALS['intersoccer_test_textdomain_loaded'][$domain] = [
            'mofile' => $mofile,
            'locale' => $locale ?: (function_exists('determine_locale') ? determine_locale() : 'en_US'),
            'via' => 'load_textdomain',
        ];
        return true;
    }
}

if (!function_exists('_n')) {
    function _n($single, $plural, $number, $domain = 'default') {
        $index = (int) $number === 1 ? 0 : 1;
        $translation = $index === 0 ? $single : $plural;
        if (function_exists('translate')) {
            $key = $single . "\0" . $plural;
            $translated = translate($key, $domain);
            if ($translated !== $key && str_contains($translated, "\0")) {
                $parts = explode("\0", $translated);
                if (isset($parts[$index])) {
                    $translation = $parts[$index];
                }
            }
        }
        if (class_exists('MockFilters') && isset(MockFilters::$filters['ngettext_' . $domain])) {
            return call_user_func(
                MockFilters::$filters['ngettext_' . $domain],
                $translation,
                $single,
                $plural,
                $number,
                $domain
            );
        }
        return $translation;
    }
}

if (!function_exists('_x')) {
    function _x($text, $context, $domain = 'default') {
        if (function_exists('translate')) {
            $key = $context . "\4" . $text;
            $translated = translate($key, $domain);
            if ($translated !== $key) {
                return $translated;
            }
        }
        return __($text, $domain);
    }
}

if (!function_exists('wp_kses')) {
    function wp_kses($string, $allowed_html, $allowed_protocols = []) {
        $string = (string) $string;
        if ($allowed_html === [] || $allowed_html === null) {
            return wp_strip_all_tags($string);
        }
        if (isset($allowed_html['a']['href']) && preg_match_all('/<a\\s+[^>]*href=(["\'])([^"\']*)\\1[^>]*>(.*?)<\\/a>/is', $string, $matches, PREG_SET_ORDER)) {
            $out = $string;
            foreach ($matches as $match) {
                $href = esc_url($match[2]);
                $inner = $match[3];
                $replacement = '<a href="' . $href . '">' . $inner . '</a>';
                $out = str_replace($match[0], $replacement, $out);
            }
            return preg_replace('/<(?!\/?a\b)[^>]+>/', '', $out);
        }
        return wp_strip_all_tags($string);
    }
}

if (!function_exists('_e')) {
    function _e($text, $domain = 'default') {
        echo $text;
    }
}

if (!function_exists('absint')) {
    function absint($value) {
        return abs((int) $value);
    }
}

if (!function_exists('add_shortcode')) {
    function add_shortcode($tag, $callback) {
        return true;
    }
}

if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10, $accepted_args = 1) {
        if (!isset($GLOBALS['intersoccer_test_actions'][$hook][$priority])) {
            $GLOBALS['intersoccer_test_actions'][$hook][$priority] = [];
        }
        $GLOBALS['intersoccer_test_actions'][$hook][$priority][] = $callback;
        if (!isset($GLOBALS['intersoccer_test_action_accepted_args'][$hook][$priority])) {
            $GLOBALS['intersoccer_test_action_accepted_args'][$hook][$priority] = [];
        }
        $GLOBALS['intersoccer_test_action_accepted_args'][$hook][$priority][] = (int) $accepted_args;
        return true;
    }
}

if (!function_exists('intersoccer_debug')) {
    function intersoccer_debug($message) {
        return;
    }
}

if (!function_exists('intersoccer_info')) {
    function intersoccer_info($message, $context = []) {
        return;
    }
}

if (!function_exists('intersoccer_warning')) {
    function intersoccer_warning($message) {
        $GLOBALS['intersoccer_test_warnings'][] = (string) $message;
    }
}

if (!function_exists('intersoccer_error')) {
    function intersoccer_error($message) {
        $GLOBALS['intersoccer_test_errors'][] = (string) $message;
    }
}

if (!function_exists('wp_get_post_terms')) {
    function wp_get_post_terms($post_id, $taxonomy, $args = []) {
        $post_id = (int) $post_id;
        if (
            isset($GLOBALS['intersoccer_test_post_terms'][$post_id][$taxonomy])
            && is_array($GLOBALS['intersoccer_test_post_terms'][$post_id][$taxonomy])
        ) {
            return $GLOBALS['intersoccer_test_post_terms'][$post_id][$taxonomy];
        }
        return [];
    }
}

if (!function_exists('is_wp_error')) {
    function is_wp_error($thing) {
        return is_object($thing) && (is_a($thing, 'WP_Error') || (isset($thing->errors) && is_array($thing->errors)));
    }
}

if (!class_exists('WP_Error')) {
    class WP_Error {
        public $errors = [];
        public $error_data = [];
        public function __construct($code = '', $message = '', $data = '') {
            if ($code !== '') {
                $this->errors[$code][] = $message;
                if ($data !== '') {
                    $this->error_data[$code] = $data;
                }
            }
        }

        public function get_error_code() {
            $codes = array_keys($this->errors);
            return $codes[0] ?? '';
        }

        public function get_error_message($code = '') {
            if ($code === '') {
                $code = $this->get_error_code();
            }
            if ($code === '' || empty($this->errors[$code])) {
                return '';
            }
            return (string) $this->errors[$code][0];
        }
    }
}

if (!function_exists('intersoccer_test_object_cache_get_store')) {
    function &intersoccer_test_object_cache_get_store() {
        if (!isset($GLOBALS['intersoccer_test_object_cache']) || !is_array($GLOBALS['intersoccer_test_object_cache'])) {
            $GLOBALS['intersoccer_test_object_cache'] = [];
        }
        return $GLOBALS['intersoccer_test_object_cache'];
    }
}

if (!function_exists('wp_cache_get')) {
    function wp_cache_get($key, $group = '', $force = false, &$found = null) {
        $store = intersoccer_test_object_cache_get_store();
        $found = isset($store[$group][$key]);
        return $found ? $store[$group][$key] : false;
    }
}

if (!function_exists('wp_cache_set')) {
    function wp_cache_set($key, $data, $group = '', $expire = 0) {
        $store = &intersoccer_test_object_cache_get_store();
        $store[$group][$key] = $data;
        return true;
    }
}

if (!function_exists('wp_cache_add')) {
    function wp_cache_add($key, $data, $group = '', $expire = 0) {
        $store = intersoccer_test_object_cache_get_store();
        if (isset($store[$group][$key])) {
            return false;
        }
        $store[$group][$key] = $data;
        return true;
    }
}

if (!function_exists('get_user_by')) {
    function get_user_by($field, $value) {
        if ($field === 'email' && isset($GLOBALS['intersoccer_test_users_by_email']) && is_array($GLOBALS['intersoccer_test_users_by_email'])) {
            $key = strtolower(trim((string) $value));
            return $GLOBALS['intersoccer_test_users_by_email'][$key] ?? false;
        }
        return false;
    }
}

if (!function_exists('get_userdata')) {
    function get_userdata($user_id) {
        return false;
    }
}

if (!function_exists('wp_verify_nonce')) {
    function wp_verify_nonce($nonce, $action = -1) {
        if ($nonce === '' || $nonce === null) {
            return false;
        }
        // Match AjaxHandlersTest + general test usage
        if ($nonce === 'valid_nonce' || $nonce === 'test-nonce' || $nonce === 'test_nonce') {
            return 1;
        }
        return false;
    }
}

if (!function_exists('wp_send_json_success')) {
    function wp_send_json_success($data = null, $status_code = null) {
        if (!empty($GLOBALS['intersoccer_test_json_capture'])) {
            $GLOBALS['intersoccer_test_json'] = ['success' => true, 'data' => $data];
            if (class_exists('CourseInfoMockData')) {
                CourseInfoMockData::$ajax_response = $GLOBALS['intersoccer_test_json'];
            }
            throw new Exception('AJAX_EXIT');
        }
        return json_encode(['success' => true, 'data' => $data]);
    }
}

if (!function_exists('wp_send_json_error')) {
    function wp_send_json_error($data = null, $status_code = null) {
        if (!empty($GLOBALS['intersoccer_test_json_capture'])) {
            $GLOBALS['intersoccer_test_json'] = ['success' => false, 'data' => $data];
            if (class_exists('CourseInfoMockData')) {
                CourseInfoMockData::$ajax_response = $GLOBALS['intersoccer_test_json'];
            }
            throw new Exception('AJAX_EXIT');
        }
        return json_encode(['success' => false, 'data' => $data]);
    }
}

if (!function_exists('get_transient')) {
    function get_transient($transient) {
        return $GLOBALS['intersoccer_test_transients'][$transient] ?? false;
    }
}

if (!function_exists('set_transient')) {
    function set_transient($transient, $value, $expiration = 0) {
        unset($expiration);
        intersoccer_test_record_write('set_transient', (string) $transient);
        $GLOBALS['intersoccer_test_transients'][$transient] = $value;
        return true;
    }
}

if (!function_exists('delete_transient')) {
    function delete_transient($transient) {
        unset($GLOBALS['intersoccer_test_transients'][$transient]);
        return true;
    }
}

if (!function_exists('date_i18n')) {
    function date_i18n($format, $timestamp = false, $gmt = false) {
        if ($timestamp === false) {
            $timestamp = time();
        }
        if (!empty($GLOBALS['intersoccer_test_date_i18n_override'])
            && is_callable($GLOBALS['intersoccer_test_date_i18n_override'])) {
            return $GLOBALS['intersoccer_test_date_i18n_override']($format, $timestamp, $gmt);
        }
        return date($format, (int) $timestamp);
    }
}

if (!function_exists('current_time')) {
    function current_time($type, $gmt = 0) {
        if ($type === 'timestamp') {
            return time();
        }
        if ($type === 'mysql') {
            return date('Y-m-d H:i:s');
        }
        // WordPress accepts PHP date format strings (e.g. 'Y-m-d').
        return date((string) $type);
    }
}

if (!function_exists('update_option')) {
    function update_option($option, $value, $autoload = null) {
        unset($autoload);
        intersoccer_test_record_write('update_option', (string) $option);
        $GLOBALS['intersoccer_test_options'][$option] = $value;
        return true;
    }
}

if (!function_exists('add_option')) {
    function add_option($option, $value = '', $deprecated = '', $autoload = 'yes') {
        unset($deprecated, $autoload);
        intersoccer_test_record_write('add_option', (string) $option);
        if (array_key_exists($option, $GLOBALS['intersoccer_test_options'] ?? [])) {
            return false;
        }
        $GLOBALS['intersoccer_test_options'][$option] = $value;
        return true;
    }
}

if (!function_exists('get_option')) {
    function get_option($option, $default = false) {
        if (array_key_exists($option, $GLOBALS['intersoccer_test_options'] ?? [])) {
            return $GLOBALS['intersoccer_test_options'][$option];
        }
        // Match WordPress default when options table is absent in unit tests.
        if ($option === 'date_format') {
            return 'F j, Y';
        }
        return $default;
    }
}

if (!function_exists('delete_option')) {
    function delete_option($option) {
        intersoccer_test_record_write('delete_option', (string) $option);
        unset($GLOBALS['intersoccer_test_options'][$option]);
        return true;
    }
}

if (!function_exists('do_action')) {
    function do_action($hook, ...$args) {
        if ($hook === 'wpml_switch_language') {
            $GLOBALS['intersoccer_test_wpml_switch_language_count'] = (int) ($GLOBALS['intersoccer_test_wpml_switch_language_count'] ?? 0) + 1;
            if (isset($args[0]) && array_key_exists('intersoccer_test_wpml_current_language', $GLOBALS)) {
                $GLOBALS['intersoccer_test_wpml_current_language'] = $args[0];
            }
        }
        if (!empty($GLOBALS['intersoccer_test_actions'][$hook]) && is_array($GLOBALS['intersoccer_test_actions'][$hook])) {
            ksort($GLOBALS['intersoccer_test_actions'][$hook]);
            foreach ($GLOBALS['intersoccer_test_actions'][$hook] as $callbacks) {
                foreach ($callbacks as $callback) {
                    if (is_callable($callback)) {
                        call_user_func_array($callback, $args);
                    }
                }
            }
        }
        return;
    }
}

if (!function_exists('is_admin')) {
    function is_admin() {
        return !empty($GLOBALS['intersoccer_test_is_admin']);
    }
}

if (!function_exists('wp_doing_ajax')) {
    function wp_doing_ajax() {
        return !empty($GLOBALS['intersoccer_test_doing_ajax']);
    }
}

if (!function_exists('did_action')) {
    function did_action($hook) {
        return 0;
    }
}

if (!function_exists('current_user_can')) {
    function current_user_can($capability, ...$args) {
        unset($args);
        if (isset($GLOBALS['intersoccer_test_user_caps']) && is_array($GLOBALS['intersoccer_test_user_caps'])) {
            return !empty($GLOBALS['intersoccer_test_user_caps'][$capability]);
        }
        return true;
    }
}

if (!function_exists('get_current_screen')) {
    function get_current_screen() {
        return $GLOBALS['intersoccer_test_current_screen'] ?? null;
    }
}

if (!function_exists('get_the_ID')) {
    function get_the_ID() {
        if (array_key_exists('intersoccer_test_the_id', $GLOBALS)) {
            return (int) $GLOBALS['intersoccer_test_the_id'];
        }
        global $post;
        return (is_object($post) && isset($post->ID)) ? (int) $post->ID : 0;
    }
}

if (!function_exists('is_user_logged_in')) {
    function is_user_logged_in() {
        return true;
    }
}

if (!function_exists('get_current_user_id')) {
    function get_current_user_id() {
        if (isset($GLOBALS['intersoccer_test_user_id'])) {
            return (int) $GLOBALS['intersoccer_test_user_id'];
        }
        return 1;
    }
}

// One player-list double for the suite. Test files also guard this name, and
// the first file PHPUnit loads would otherwise win for every later test.
if (!function_exists('intersoccer_get_user_players')) {
    function intersoccer_get_user_players($user_id) {
        if (
            isset($GLOBALS['pv152_admin_test_players'])
            && is_array($GLOBALS['pv152_admin_test_players'])
            && array_key_exists($user_id, $GLOBALS['pv152_admin_test_players'])
        ) {
            $roster = $GLOBALS['pv152_admin_test_players'][$user_id];
            return is_array($roster) ? $roster : [];
        }
        if (isset($GLOBALS['intersoccer_test_user_players']) && is_array($GLOBALS['intersoccer_test_user_players'])) {
            return $GLOBALS['intersoccer_test_user_players'];
        }
        return [];
    }
}

// Test doubles for player enrichment (OrderMeta*). Prefer globals so suite load order cannot shadow mocks.
if (!defined('INTERSOCCER_TEST_LOAD_REAL_CHECKOUT') && !function_exists('intersoccer_get_player_details')) {
    function intersoccer_get_player_details($user_id, $player_index) {
        if (isset($GLOBALS['intersoccer_test_player_details']) && is_array($GLOBALS['intersoccer_test_player_details'])) {
            return $GLOBALS['intersoccer_test_player_details'];
        }
        return [
            'first_name' => 'Unknown',
            'last_name' => 'Player',
            'name' => 'Unknown Player',
            'dob' => '',
            'gender' => '',
            'medical_conditions' => '',
            'player_id' => '',
        ];
    }
}

if (!function_exists('intersoccer_get_player_by_id')) {
    function intersoccer_get_player_by_id($user_id, $player_id) {
        if (isset($GLOBALS['intersoccer_test_player_by_id']) && is_callable($GLOBALS['intersoccer_test_player_by_id'])) {
            return call_user_func($GLOBALS['intersoccer_test_player_by_id'], $user_id, $player_id);
        }
        return null;
    }
}

if (!function_exists('intersoccer_get_player_by_index')) {
    function intersoccer_get_player_by_index($user_id, $player_index) {
        if (isset($GLOBALS['intersoccer_test_player_by_index']) && is_callable($GLOBALS['intersoccer_test_player_by_index'])) {
            return call_user_func($GLOBALS['intersoccer_test_player_by_index'], $user_id, $player_index);
        }
        return null;
    }
}

if (!function_exists('intersoccer_resolve_intersoccer_players_meta_key')) {
    /**
     * Stub for player-management-plugin's sparse-key resolution helper.
     *
     * Production code guards with function_exists(); this stub enables
     * PlayersMetaKeyResolutionTest to run standalone without the sibling repo.
     *
     * @param array      $players   Player rows keyed by meta index.
     * @param int|string $requested Requested index or ordinal.
     * @return int|string|null Resolved key or null.
     */
    function intersoccer_resolve_intersoccer_players_meta_key(array $players, $requested) {
        if ($players === []) {
            return null;
        }
        if ($requested === null || $requested === '') {
            return null;
        }
        if (array_key_exists($requested, $players)) {
            return $requested;
        }

        $as_int = null;
        if (is_int($requested)) {
            $as_int = $requested;
        } elseif (is_string($requested) && $requested !== '' && ctype_digit($requested)) {
            $as_int = (int) $requested;
        }
        if ($as_int !== null && array_key_exists($as_int, $players)) {
            return $as_int;
        }
        if ($as_int === null) {
            return null;
        }

        $keys = array_keys($players);
        if ($as_int >= 0 && $as_int < count($keys)) {
            return $keys[$as_int];
        }

        return null;
    }
}

if (!function_exists('get_user_meta')) {
    function get_user_meta($user_id, $key = '', $single = false) {
        $value = $GLOBALS['intersoccer_test_user_meta'][$user_id][$key] ?? ($single ? '' : []);
        if ($single) {
            return is_array($value) && $value === [] ? '' : $value;
        }
        return is_array($value) ? $value : [$value];
    }
}

if (!function_exists('update_user_meta')) {
    function update_user_meta($user_id, $key, $value) {
        $GLOBALS['intersoccer_test_user_meta'][$user_id][$key] = $value;
        return true;
    }
}

// Load the plugin files we need for testing
require_once dirname(__DIR__) . '/includes/woocommerce/product-course.php';

if (!function_exists('intersoccer_test_record_meta_access')) {
    function intersoccer_test_record_meta_access($function, ...$parts) {
        if (!isset($GLOBALS['intersoccer_test_meta_access_log']) || !is_array($GLOBALS['intersoccer_test_meta_access_log'])) {
            return;
        }
        $GLOBALS['intersoccer_test_meta_access_log'][] = array_merge([(string) $function], $parts);
    }
}

// Define basic WordPress functions that our tests need
if (!function_exists('get_post_meta')) {
    function get_post_meta($post_id, $key = '', $single = false) {
        intersoccer_test_record_meta_access('get_post_meta', $post_id, $key, $single);
        if ($key === '' || $key === null) {
            $out = [];
            if (class_exists('MockMetaData') && isset(MockMetaData::$data[$post_id]) && is_array(MockMetaData::$data[$post_id])) {
                foreach (MockMetaData::$data[$post_id] as $meta_key => $meta_value) {
                    $out[$meta_key] = is_array($meta_value) ? $meta_value : [$meta_value];
                }
            }
            if (!empty($GLOBALS['intersoccer_test_wcml_filter_all_meta'])) {
                $lang = (string) ($GLOBALS['intersoccer_test_wpml_current_language'] ?? '');
                if ($lang !== '' && $lang !== 'all' && !empty($GLOBALS['intersoccer_test_term_translations']) && is_array($GLOBALS['intersoccer_test_term_translations'])) {
                    foreach ($out as $meta_key => $meta_value) {
                        $meta_key = (string) $meta_key;
                        if (strpos($meta_key, 'attribute_') !== 0) {
                            continue;
                        }
                        $taxonomy = substr($meta_key, 10);
                        $slug = is_array($meta_value) ? (string) ($meta_value[0] ?? '') : (string) $meta_value;
                        if ($slug === '' || empty($GLOBALS['intersoccer_test_term_translations'][$taxonomy])) {
                            continue;
                        }
                        $maps = $GLOBALS['intersoccer_test_term_translations'][$taxonomy];
                        if (isset($maps[$slug][$lang]) && $maps[$slug][$lang]) {
                            $out[$meta_key] = [(string) $maps[$slug][$lang]];
                            continue;
                        }
                        foreach ($maps as $source_slug => $map) {
                            if (!is_array($map)) {
                                continue;
                            }
                            if (in_array($slug, $map, true) && !empty($map[$lang])) {
                                $out[$meta_key] = [(string) $map[$lang]];
                                break;
                            }
                        }
                    }
                }
            }
            return $out;
        }
        if (class_exists('CourseInfoMockData') && isset(CourseInfoMockData::$post_meta[$post_id][$key])) {
            return CourseInfoMockData::$post_meta[$post_id][$key];
        }
        if (class_exists('MockMetaData') && isset(MockMetaData::$data[$post_id][$key])) {
            return MockMetaData::$data[$post_id][$key];
        }
        return $single ? '' : [];
    }
}

if (!function_exists('intersoccer_test_record_write')) {
    function intersoccer_test_record_write($function, ...$parts) {
        if (!isset($GLOBALS['intersoccer_test_meta_write_log']) || !is_array($GLOBALS['intersoccer_test_meta_write_log'])) {
            return;
        }
        $GLOBALS['intersoccer_test_meta_write_log'][] = array_merge([(string) $function], $parts);
    }
}

if (!function_exists('update_post_meta')) {
    function update_post_meta($post_id, $key, $value) {
        intersoccer_test_record_write('update_post_meta', (int) $post_id, (string) $key);
        if (!empty($GLOBALS['intersoccer_test_record_update_post_meta'])) {
            if (!isset($GLOBALS['intersoccer_test_update_post_meta_calls']) || !is_array($GLOBALS['intersoccer_test_update_post_meta_calls'])) {
                $GLOBALS['intersoccer_test_update_post_meta_calls'] = [];
            }
            $GLOBALS['intersoccer_test_update_post_meta_calls'][] = [$post_id, $key, $value];
        }
        if (class_exists('MockMetaData')) {
            MockMetaData::$data[$post_id][$key] = $value;
            return true;
        }
        return true;
    }
}

if (!function_exists('add_post_meta')) {
    function add_post_meta($post_id, $key, $value, $unique = false) {
        intersoccer_test_record_write('add_post_meta', (int) $post_id, (string) $key);
        if ($unique && class_exists('MockMetaData') && isset(MockMetaData::$data[$post_id][$key])) {
            return false;
        }
        if (class_exists('MockMetaData')) {
            MockMetaData::$data[$post_id][$key] = $value;
        }
        return true;
    }
}

if (!function_exists('delete_post_meta')) {
    function delete_post_meta($post_id, $key) {
        intersoccer_test_record_write('delete_post_meta', (int) $post_id, (string) $key);
        if (class_exists('MockMetaData') && isset(MockMetaData::$data[$post_id][$key])) {
            unset(MockMetaData::$data[$post_id][$key]);
            return true;
        }
        return true;
    }
}

if (!function_exists('wp_set_object_terms')) {
    function wp_set_object_terms($object_id, $terms, $taxonomy, $append = false) {
        intersoccer_test_record_write('wp_set_object_terms', (int) $object_id, (string) $taxonomy);
        if (isset($GLOBALS['intersoccer_test_wp_set_object_terms']) && is_callable($GLOBALS['intersoccer_test_wp_set_object_terms'])) {
            return call_user_func($GLOBALS['intersoccer_test_wp_set_object_terms'], $object_id, $terms, $taxonomy, $append);
        }
        return [];
    }
}

if (!function_exists('update_meta_cache')) {
    function update_meta_cache($meta_type, $object_ids) {
        intersoccer_test_record_meta_access('update_meta_cache', $meta_type, $object_ids);
        return [];
    }
}

if (!function_exists('update_postmeta_cache')) {
    function update_postmeta_cache($post_ids, $force = true) {
        return true;
    }
}

if (!function_exists('wp_cache_delete')) {
    function wp_cache_delete($key, $group = '') {
        $store = &intersoccer_test_object_cache_get_store();
        if (isset($store[$group][$key])) {
            unset($store[$group][$key]);
            return true;
        }
        return false;
    }
}

if (!function_exists('get_post_field')) {
    function get_post_field($field, $post = null, $context = 'display') {
        $post_id = is_object($post) ? (int) ($post->ID ?? 0) : (int) $post;
        if (
            $post_id > 0
            && isset($GLOBALS['intersoccer_test_post_fields'][$post_id])
            && is_array($GLOBALS['intersoccer_test_post_fields'][$post_id])
            && array_key_exists($field, $GLOBALS['intersoccer_test_post_fields'][$post_id])
        ) {
            return $GLOBALS['intersoccer_test_post_fields'][$post_id][$field];
        }
        return '';
    }
}

if (!function_exists('wp_get_post_parent_id')) {
    function wp_get_post_parent_id($post_id) {
        $post_id = (int) $post_id;
        $map = $GLOBALS['intersoccer_test_wp_get_post_parent_id_map'] ?? null;
        if (is_array($map) && array_key_exists($post_id, $map)) {
            return (int) $map[$post_id];
        }
        if (isset($GLOBALS['intersoccer_test_wp_get_post_parent_id_default'])) {
            return (int) $GLOBALS['intersoccer_test_wp_get_post_parent_id_default'];
        }
        return 0;
    }
}

if (!function_exists('get_the_terms')) {
    function get_the_terms($post, $taxonomy) {
        return false;
    }
}

if (!function_exists('wp_list_pluck')) {
    function wp_list_pluck($list, $field, $index_key = null) {
        return [];
    }
}

if (!function_exists('wc_add_notice')) {
    function wc_add_notice($message, $notice_type = 'success', $data = []) {
        if (!isset($GLOBALS['wc_notices'])) {
            $GLOBALS['wc_notices'] = [];
        }
        $GLOBALS['wc_notices'][] = [
            'message' => $message,
            'type' => $notice_type,
            'data' => $data,
        ];
    }
}

if (!function_exists('wc_get_account_endpoint_url')) {
    function wc_get_account_endpoint_url($endpoint) {
        global $intersoccer_test_myaccount_permalink;
        if (isset($intersoccer_test_myaccount_permalink) && $intersoccer_test_myaccount_permalink === '') {
            return '';
        }
        return 'http://example.com/my-account/' . $endpoint . '/';
    }
}

if (!function_exists('wp_login_url')) {
    function wp_login_url($redirect = '', $force_reauth = false) {
        return 'http://example.com/wp-login.php';
    }
}

if (!function_exists('esc_url')) {
    function esc_url($url, $protocols = null, $_context = 'display') {
        return htmlspecialchars((string) $url, ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('wp_unslash')) {
    function wp_unslash($value) {
        return is_array($value)
            ? array_map('wp_unslash', $value)
            : stripslashes((string) $value);
    }
}

if (!function_exists('is_serialized')) {
    /**
     * WordPress is_serialized(), including the enum token added in 6.1.
     */
    function is_serialized($data, $strict = true) {
        if (!is_string($data)) {
            return false;
        }
        $data = trim($data);
        if ('N;' === $data) {
            return true;
        }
        if (strlen($data) < 4) {
            return false;
        }
        if (':' !== $data[1]) {
            return false;
        }
        if ($strict) {
            $lastc = substr($data, -1);
            if (';' !== $lastc && '}' !== $lastc) {
                return false;
            }
        } else {
            $semicolon = strpos($data, ';');
            $brace = strpos($data, '}');
            if (false === $semicolon && false === $brace) {
                return false;
            }
            if (false !== $semicolon && $semicolon < 3) {
                return false;
            }
            if (false !== $brace && $brace < 4) {
                return false;
            }
        }
        $token = $data[0];
        switch ($token) {
            case 's':
                if ($strict) {
                    if ('"' !== substr($data, -2, 1)) {
                        return false;
                    }
                } elseif (!str_contains($data, '"')) {
                    return false;
                }
                // Fall through.
            case 'a':
            case 'O':
            case 'E':
                return (bool) preg_match("/^{$token}:[0-9]+:/s", $data);
            case 'b':
            case 'i':
            case 'd':
                $end = $strict ? '$' : '';
                return (bool) preg_match("/^{$token}:[0-9.E+-]+;{$end}/", $data);
        }
        return false;
    }
}

if (!function_exists('maybe_unserialize')) {
    /**
     * WordPress maybe_unserialize().
     */
    function maybe_unserialize($data) {
        if (is_serialized($data)) {
            return @unserialize(trim($data));
        }
        return $data;
    }
}

if (!function_exists('maybe_serialize')) {
    function maybe_serialize($data) {
        if (is_array($data) || is_object($data)) {
            return serialize($data);
        }
        return $data;
    }
}

if (!function_exists('taxonomy_exists')) {
    function taxonomy_exists($taxonomy) {
        return true;
    }
}

if (!function_exists('get_term')) {
    function get_term($term, $taxonomy = '', $output = OBJECT, $filter = 'raw') {
        $term_id = is_object($term) ? (int) ($term->term_id ?? 0) : (int) $term;
        if (
            $term_id > 0
            && !empty($GLOBALS['intersoccer_test_wpml_simulate_term_filters'])
            && empty($GLOBALS['intersoccer_test_wpml_suppress_term_filters'])
            && isset($GLOBALS['intersoccer_test_wpml_term_id_for_current_lang'])
            && is_callable($GLOBALS['intersoccer_test_wpml_term_id_for_current_lang'])
        ) {
            $term_id = (int) call_user_func($GLOBALS['intersoccer_test_wpml_term_id_for_current_lang'], $term_id);
        }
        if ($term_id > 0 && !empty($GLOBALS['intersoccer_test_terms'][$term_id])) {
            $row = $GLOBALS['intersoccer_test_terms'][$term_id];
            return (object) [
                'term_id' => $term_id,
                'name' => $row['name'] ?? '',
                'slug' => $row['slug'] ?? sanitize_title($row['name'] ?? ''),
                'taxonomy' => $row['taxonomy'] ?? $taxonomy,
            ];
        }
        return null;
    }
}

if (!function_exists('intersoccer_test_wpml_term_query_language')) {
    /**
     * Language get_term_by/get_terms should honor.
     *
     * Raw "all" normally means every language. When the storefront flag is set,
     * "all" is not legal and the query uses wpml_current_language (the default).
     */
    function intersoccer_test_wpml_term_query_language() {
        if (empty($GLOBALS['intersoccer_test_wpml_filter_get_term_by_to_current_language'])) {
            return '';
        }
        $lang = (string) ($GLOBALS['intersoccer_test_wpml_current_language'] ?? 'en');
        if (
            $lang === 'all'
            && !empty($GLOBALS['intersoccer_test_wpml_storefront_all_is_default'])
            && function_exists('apply_filters')
        ) {
            $effective = apply_filters('wpml_current_language', 'en');
            if (is_string($effective) && $effective !== '') {
                return $effective;
            }
        }

        return $lang;
    }
}

if (!function_exists('get_term_by')) {
    function get_term_by($field, $value, $taxonomy = '', $output = OBJECT, $filter = 'raw') {
        if (!empty($GLOBALS['intersoccer_test_terms']) && is_array($GLOBALS['intersoccer_test_terms'])) {
            if (($field === 'id' || $field === 'term_id') && isset($GLOBALS['intersoccer_test_terms'][(int) $value])) {
                $term_id = (int) $value;
                $row = $GLOBALS['intersoccer_test_terms'][$term_id];
                if ($taxonomy === '' || !isset($row['taxonomy']) || $row['taxonomy'] === $taxonomy) {
                    return get_term($term_id, $taxonomy);
                }
            }
            $current_lang = intersoccer_test_wpml_term_query_language();
            foreach ($GLOBALS['intersoccer_test_terms'] as $term_id => $row) {
                if ($taxonomy !== '' && isset($row['taxonomy']) && $row['taxonomy'] !== $taxonomy) {
                    continue;
                }
                if ($current_lang !== '' && $current_lang !== 'all' && isset($row['wpml_lang']) && (string) $row['wpml_lang'] !== $current_lang) {
                    continue;
                }
                if ($field === 'name' && isset($row['name'])) {
                    $stored_name = (string) $row['name'];
                    $needle = (string) $value;
                    $name_matches = !empty($GLOBALS['intersoccer_test_get_term_by_name_case_insensitive'])
                        ? strcasecmp($stored_name, $needle) === 0
                        : $stored_name === $needle;
                    if ($name_matches) {
                        return get_term((int) $term_id, $taxonomy);
                    }
                }
                if ($field === 'slug') {
                    $slug = $row['slug'] ?? sanitize_title($row['name'] ?? '');
                    if ((string) $slug === (string) $value) {
                        return get_term((int) $term_id, $taxonomy);
                    }
                }
            }
        }
        return false;
    }
}

if (!function_exists('get_terms')) {
    function get_terms($args = []) {
        $taxonomy = is_array($args) ? (string) ($args['taxonomy'] ?? '') : '';
        if ($taxonomy === '' || empty($GLOBALS['intersoccer_test_terms']) || !is_array($GLOBALS['intersoccer_test_terms'])) {
            return [];
        }
        $current_lang = empty($GLOBALS['intersoccer_test_wpml_suppress_term_filters'])
            ? intersoccer_test_wpml_term_query_language()
            : '';
        $out = [];
        foreach ($GLOBALS['intersoccer_test_terms'] as $term_id => $row) {
            if (!is_array($row) || ($row['taxonomy'] ?? '') !== $taxonomy) {
                continue;
            }
            if ($current_lang !== '' && $current_lang !== 'all' && isset($row['wpml_lang']) && (string) $row['wpml_lang'] !== $current_lang) {
                continue;
            }
            $out[] = (object) [
                'term_id' => (int) $term_id,
                'name' => $row['name'] ?? '',
                'slug' => $row['slug'] ?? sanitize_title($row['name'] ?? ''),
                'taxonomy' => $taxonomy,
            ];
        }
        return $out;
    }
}

if (!function_exists('intersoccer_get_product_type')) {
    function intersoccer_get_product_type($product_id) {
        if (class_exists('TestProductTypeRegistry') && TestProductTypeRegistry::get($product_id) !== null) {
            return TestProductTypeRegistry::get($product_id);
        }
        if (isset($GLOBALS['intersoccer_test_product_type'])) {
            return $GLOBALS['intersoccer_test_product_type'];
        }
        return null;
    }
}

if (!function_exists('intersoccer_is_camp')) {
    function intersoccer_is_camp($product_id) {
        return intersoccer_get_product_type($product_id) === 'camp';
    }
}

if (!function_exists('intersoccer_is_course')) {
    function intersoccer_is_course($product_id) {
        return intersoccer_get_product_type($product_id) === 'course';
    }
}

if (!function_exists('intersoccer_is_birthday')) {
    function intersoccer_is_birthday($product_id) {
        return intersoccer_get_product_type($product_id) === 'birthday';
    }
}

if (!function_exists('wc_get_product')) {
    function wc_get_product($product_id) {
        if (isset($GLOBALS['intersoccer_test_products'][$product_id])) {
            return $GLOBALS['intersoccer_test_products'][$product_id];
        }
        if (isset($GLOBALS['intersoccer_wc_get_product_callback']) && is_callable($GLOBALS['intersoccer_wc_get_product_callback'])) {
            return call_user_func($GLOBALS['intersoccer_wc_get_product_callback'], $product_id);
        }
        if (isset($GLOBALS['mock_wc_get_product']) && is_callable($GLOBALS['mock_wc_get_product'])) {
            return call_user_func($GLOBALS['mock_wc_get_product'], $product_id);
        }
        return new class($product_id) {
            private $id;
            private $price = 100.00;
            public function __construct($id) { $this->id = (int) $id; }
            public function get_id() { return $this->id; }
            public function get_name() { return $GLOBALS['intersoccer_test_product_name'] ?? ''; }
            public function get_slug() { return sanitize_title($GLOBALS['intersoccer_test_product_name'] ?? ''); }
            public function get_attributes() { return []; }
            public function get_price() { return $this->price; }
            public function is_type($type) { return $type === 'simple'; }
            public function get_parent_id() { return 0; }
            public function get_attribute($name) { return ''; }
        };
    }
}

if (!function_exists('clean_post_cache')) {
    function clean_post_cache($post_id) {
        return true;
    }
}

if (!function_exists('wc_get_product_terms')) {
    function wc_get_product_terms($product_id, $taxonomy, $args = []) {
        $product_id = (int) $product_id;
        $fields = isset($args['fields']) ? $args['fields'] : 'names';
        if ($fields === 'ids' && isset($GLOBALS['intersoccer_test_product_term_ids'][$product_id][$taxonomy])) {
            return $GLOBALS['intersoccer_test_product_term_ids'][$product_id][$taxonomy];
        }
        if (isset($GLOBALS['intersoccer_test_product_terms'][$product_id][$taxonomy])) {
            return $GLOBALS['intersoccer_test_product_terms'][$product_id][$taxonomy];
        }
        return [];
    }
}

if (!function_exists('wc_get_orders')) {
    function wc_get_orders($args = []) {
        if (isset($GLOBALS['intersoccer_test_wc_get_orders']) && is_callable($GLOBALS['intersoccer_test_wc_get_orders'])) {
            return call_user_func($GLOBALS['intersoccer_test_wc_get_orders'], $args);
        }
        return [];
    }
}

if (!function_exists('wc_get_order')) {
    function wc_get_order($order_id) {
        $order_id = (int) $order_id;
        if (isset($GLOBALS['intersoccer_test_orders'][$order_id])) {
            return $GLOBALS['intersoccer_test_orders'][$order_id];
        }
        return null;
    }
}

if (!function_exists('remove_accents')) {
    /**
     * Deterministic stand-in for WordPress remove_accents().
     *
     * The table is the WordPress 6.7.1 UTF-8 map for French and German letters,
     * including the de* overrides (ä -> ae, ß -> ss). It is not WordPress's full
     * table, ISO-8859-1 branch, or intl NFC normalization. iconv transliteration
     * is not used, because glibc turns "è" into a backtick on some images.
     *
     * @param string $text
     * @param string $locale Empty uses get_locale() when that function exists.
     */
    function remove_accents($text, $locale = '') {
        $text = (string) $text;
        if (!preg_match('/[\x80-\xff]/', $text)) {
            return $text;
        }

        if ($locale === '' && function_exists('get_locale')) {
            $locale = (string) get_locale();
        }

        $chars = [
            'À' => 'A', 'Á' => 'A', 'Â' => 'A', 'Ã' => 'A', 'Ä' => 'A', 'Å' => 'A',
            'Æ' => 'AE', 'Ç' => 'C',
            'È' => 'E', 'É' => 'E', 'Ê' => 'E', 'Ë' => 'E',
            'Ì' => 'I', 'Í' => 'I', 'Î' => 'I', 'Ï' => 'I',
            'Ò' => 'O', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ö' => 'O', 'Ø' => 'O',
            'Ù' => 'U', 'Ú' => 'U', 'Û' => 'U', 'Ü' => 'U',
            'Ý' => 'Y', 'ß' => 's',
            'à' => 'a', 'á' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'å' => 'a',
            'æ' => 'ae', 'ç' => 'c',
            'è' => 'e', 'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'ì' => 'i', 'í' => 'i', 'î' => 'i', 'ï' => 'i',
            'ò' => 'o', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o', 'ø' => 'o',
            'ù' => 'u', 'ú' => 'u', 'û' => 'u', 'ü' => 'u',
            'ý' => 'y', 'ÿ' => 'y',
            'Œ' => 'OE', 'œ' => 'oe',
        ];
        if (str_starts_with($locale, 'de')) {
            $chars['Ä'] = 'Ae';
            $chars['ä'] = 'ae';
            $chars['Ö'] = 'Oe';
            $chars['ö'] = 'oe';
            $chars['Ü'] = 'Ue';
            $chars['ü'] = 'ue';
            $chars['ß'] = 'ss';
        }

        return strtr($text, $chars);
    }
}
