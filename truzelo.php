<?php
/**
 * Plugin Name: Truzelo Email Verification
 * Plugin URI: https://truzelo.com/wordpress-email-verification-plugin
 * Description: Stops fake, mistyped and disposable email addresses in your forms — registration, WooCommerce checkout, comments, Contact Form 7, WPForms, Elementor Forms, Gravity Forms and Fluent Forms — using the Truzelo API.
 * Version: 1.1.0
 * Author: Truzelo
 * Author URI: https://truzelo.com
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: truzelo-email-verification
 * Requires at least: 5.8
 * Requires PHP: 7.4
 */
if (!defined('ABSPATH')) exit;

final class Truzelo_Verifier {
    const OPT = 'truzelo_verifier_options';
    private static $cache = [];

    public static function init() {
        add_action('admin_menu', [__CLASS__, 'menu']);
        add_action('admin_init', [__CLASS__, 'register_settings']);
        $o = self::opts();
        if (empty($o['api_key'])) return;
        if (!empty($o['on_register'])) add_filter('registration_errors', [__CLASS__, 'on_register'], 10, 3);
        if (!empty($o['on_woo'])) add_action('woocommerce_after_checkout_validation', [__CLASS__, 'on_woo'], 10, 2);
        if (!empty($o['on_comments'])) add_filter('preprocess_comment', [__CLASS__, 'on_comment']);
        if (!empty($o['on_cf7'])) { add_filter('wpcf7_validate_email*', [__CLASS__, 'on_cf7'], 20, 2); add_filter('wpcf7_validate_email', [__CLASS__, 'on_cf7'], 20, 2); }
        if (!empty($o['on_wpforms'])) add_action('wpforms_process', [__CLASS__, 'on_wpforms'], 10, 3);
        if (!empty($o['on_elementor'])) add_action('elementor_pro/forms/validation/email', [__CLASS__, 'on_elementor'], 10, 3);
        if (!empty($o['on_gravity'])) add_filter('gform_field_validation', [__CLASS__, 'on_gravity'], 10, 4);
        if (!empty($o['on_fluent'])) add_filter('fluentform/validate_input_item_input_email', [__CLASS__, 'on_fluent'], 10, 5);
    }

    public static function links($l) { array_unshift($l, '<a href="' . esc_url(admin_url('options-general.php?page=truzelo')) . '">' . esc_html__('Settings', 'truzelo-email-verification') . '</a>'); return $l; }

    public static function opts() {
        return wp_parse_args(get_option(self::OPT, []), [
            'api_url' => 'https://truzelo.com', 'api_key' => '',
            'on_register' => 1, 'on_woo' => 1, 'on_comments' => 0, 'on_cf7' => 1, 'on_wpforms' => 1, 'on_elementor' => 1, 'on_gravity' => 1, 'on_fluent' => 1,
            'block_invalid' => 1, 'block_disposable' => 1, 'block_catch_all' => 0, 'block_unknown' => 0,
            'message' => 'Please enter a valid, permanent email address.',
        ]);
    }

    /** Returns the API result array, or null when the API cannot be reached (we never block users because of an outage). */
    public static function check($email) {
        $email = strtolower(trim((string) $email));
        if (!is_email($email)) return ['status' => 'invalid'];
        if (isset(self::$cache[$email])) return self::$cache[$email];
        $t = get_transient('truzelo_' . md5($email));
        if ($t !== false) return self::$cache[$email] = $t;
        $o = self::opts();
        $res = wp_remote_post(trailingslashit($o['api_url']) . 'api/verify', [
            'timeout' => 25,
            'headers' => ['Authorization' => 'Bearer ' . $o['api_key'], 'Content-Type' => 'application/json'],
            'body'    => wp_json_encode(['email' => $email, 'mode' => 'quick']),
        ]);
        if (is_wp_error($res) || wp_remote_retrieve_response_code($res) !== 200) return null;
        $data = json_decode(wp_remote_retrieve_body($res), true);
        if (!is_array($data) || empty($data['status'])) return null;
        if ($data['status'] !== 'unknown') set_transient('truzelo_' . md5($email), $data, DAY_IN_SECONDS);
        return self::$cache[$email] = $data;
    }

    public static function blocked($email) {
        $r = self::check($email); if (!$r) return false; $o = self::opts(); $s = $r['status'];
        return ($o['block_invalid'] && in_array($s, ['invalid', 'disabled', 'spamtrap'], true))
            || ($o['block_disposable'] && $s === 'disposable')
            || ($o['block_catch_all'] && $s === 'catch_all')
            || ($o['block_unknown'] && $s === 'unknown');
    }

    public static function on_register($errors, $login, $email) { if (self::blocked($email)) $errors->add('truzelo_email', esc_html(self::opts()['message'])); return $errors; }
    public static function on_woo($data, $errors) { if (!empty($data['billing_email']) && self::blocked($data['billing_email'])) $errors->add('validation', esc_html(self::opts()['message'])); }
    public static function on_comment($c) { if (!is_user_logged_in() && !empty($c['comment_author_email']) && self::blocked($c['comment_author_email'])) wp_die(esc_html(self::opts()['message']), 400); return $c; }
    public static function on_cf7($result, $tag) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- runs inside Contact Form 7's own validated submission.
        $v = isset($_POST[$tag->name]) ? sanitize_email(wp_unslash($_POST[$tag->name])) : '';
        if ($v && self::blocked($v)) $result->invalidate($tag, self::msg());
        return $result;
    }

    public static function msg() { return esc_html(self::opts()['message']); }
    /** WPForms: every email field in the form */
    public static function on_wpforms($fields, $entry, $form_data) {
        if (!function_exists('wpforms')) return;
        foreach ((array) $fields as $id => $f) {
            if (($f['type'] ?? '') !== 'email' || empty($f['value'])) continue;
            $v = is_array($f['value']) ? reset($f['value']) : $f['value'];
            if (self::blocked($v)) wpforms()->process->errors[$form_data['id']][$id] = self::msg();
        }
    }
    /** Elementor Pro Forms */
    public static function on_elementor($field, $record, $ajax_handler) { if (!empty($field['value']) && self::blocked($field['value'])) $ajax_handler->add_error($field['id'], self::msg()); }
    /** Gravity Forms */
    public static function on_gravity($result, $value, $form, $field) {
        if (!is_object($field) || ($field->type ?? '') !== 'email' || empty($result['is_valid'])) return $result;
        $v = is_array($value) ? reset($value) : $value;
        if ($v && self::blocked($v)) { $result['is_valid'] = false; $result['message'] = self::msg(); }
        return $result;
    }
    /** Fluent Forms */
    public static function on_fluent($error, $field, $formData, $fields, $form) {
        $name = $field['name'] ?? ($field['raw']['attributes']['name'] ?? '');
        $v = $name && isset($formData[$name]) ? $formData[$name] : '';
        if (is_string($v) && $v !== '' && self::blocked($v)) return [self::msg()];
        return $error;
    }

    public static function menu() { add_options_page('Truzelo', 'Truzelo', 'manage_options', 'truzelo', [__CLASS__, 'page']); }
    public static function register_settings() {
        register_setting('truzelo_verifier', self::OPT, ['sanitize_callback' => function ($in) {
            $o = self::opts(); $out = [];
            $out['api_url'] = esc_url_raw($in['api_url'] ?? $o['api_url']);
            $key = trim((string) ($in['api_key'] ?? ''));
            $out['api_key'] = ($key === '' || strpos($key, '•') !== false) ? $o['api_key'] : sanitize_text_field($key); // keep saved key if field left masked
            foreach (['on_register', 'on_woo', 'on_comments', 'on_cf7', 'on_wpforms', 'on_elementor', 'on_gravity', 'on_fluent', 'block_invalid', 'block_disposable', 'block_catch_all', 'block_unknown'] as $k) $out[$k] = empty($in[$k]) ? 0 : 1;
            $out['message'] = sanitize_text_field($in['message'] ?? $o['message']);
            return $out;
        }]);
    }
    public static function page() {
        if (!current_user_can('manage_options')) return; $o = self::opts(); $n = self::OPT;
        $masked = $o['api_key'] ? substr($o['api_key'], 0, 18) . '••••••••' : '';
        $test = null; if (isset($_GET['truzelo_test']) && check_admin_referer('truzelo_test')) $test = self::check('test@' . wp_parse_url(home_url(), PHP_URL_HOST));
        ?>
        <div class="wrap"><h1>Truzelo</h1>
        <p>Don’t have a key yet? <a href="https://truzelo.com/#s-access" target="_blank" rel="noopener">Create a free Truzelo account</a> (100 free credits + 25 free checks every day). Then paste an API key from <strong>Truzelo dashboard → API &amp; keys</strong>. Tip: give this key only the <em>Verify</em> permission. The key stays on your server and is never printed in page HTML.</p>
        <form method="post" action="options.php"><?php settings_fields('truzelo_verifier'); ?>
        <table class="form-table">
          <tr><th>API URL</th><td><input class="regular-text" name="<?php echo esc_attr($n); ?>[api_url]" value="<?php echo esc_attr($o['api_url']); ?>"></td></tr>
          <tr><th>API key</th><td><input class="regular-text" name="<?php echo esc_attr($n); ?>[api_key]" value="<?php echo esc_attr($masked); ?>" placeholder="rv_live_…" autocomplete="off"></td></tr>
          <tr><th>Check emails on</th><td>
            <?php foreach (['on_register' => 'User registration', 'on_woo' => 'WooCommerce checkout', 'on_comments' => 'Comments (guests)', 'on_cf7' => 'Contact Form 7', 'on_wpforms' => 'WPForms', 'on_elementor' => 'Elementor Pro forms', 'on_gravity' => 'Gravity Forms', 'on_fluent' => 'Fluent Forms'] as $k => $l) : ?>
            <label><input type="checkbox" name="<?php echo esc_attr($n . '[' . $k . ']'); ?>" value="1" <?php checked($o[$k]); ?>> <?php echo esc_html($l); ?></label><br>
            <?php endforeach; ?></td></tr>
          <tr><th>Block these results</th><td>
            <?php foreach (['block_invalid' => 'Invalid / disabled / spam-trap', 'block_disposable' => 'Disposable', 'block_catch_all' => 'Catch-all (not recommended)', 'block_unknown' => 'Unknown (not recommended)'] as $k => $l) : ?>
            <label><input type="checkbox" name="<?php echo esc_attr($n . '[' . $k . ']'); ?>" value="1" <?php checked($o[$k]); ?>> <?php echo esc_html($l); ?></label><br>
            <?php endforeach; ?><p class="description">If the API can't be reached, visitors are never blocked.</p></td></tr>
          <tr><th>Error message</th><td><input class="large-text" name="<?php echo esc_attr($n); ?>[message]" value="<?php echo esc_attr($o['message']); ?>"></td></tr>
        </table><?php submit_button(); ?></form>
        <p><a class="button" href="<?php echo esc_url(wp_nonce_url(add_query_arg('truzelo_test', 1), 'truzelo_test')); ?>">Test connection</a>
        <?php if ($test !== null) echo $test ? ' <strong style="color:#16a34a">Connected ✓</strong> (sample result: ' . esc_html($test['status']) . ')' : ' <strong style="color:#dc2626">Could not reach the API — check the URL and key.</strong>'; ?></p></div>
        <?php
    }
}
add_action('plugins_loaded', ['Truzelo_Verifier', 'init']);
add_filter('plugin_action_links_' . plugin_basename(__FILE__), ['Truzelo_Verifier', 'links']);
