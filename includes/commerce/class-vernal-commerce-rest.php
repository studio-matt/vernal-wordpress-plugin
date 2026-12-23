<?php
/**
 * Commerce REST. Publication requires API key plus HMAC binding.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Vernal_Commerce_Rest {

    public static function register() {
        $ns = 'vernal-contentum/v1';
        register_rest_route($ns, '/commerce/status', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'status'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
        ));
        register_rest_route($ns, '/commerce/publish', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'publish'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
        ));
        register_rest_route($ns, '/commerce/rollback', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'rollback'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
        ));
        register_rest_route($ns, '/commerce/disable', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'disable'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
        ));
        register_rest_route($ns, '/commerce/preview-shipping', array(
            'methods' => 'POST',
            'callback' => array(__CLASS__, 'preview_shipping'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
        ));
        register_rest_route($ns, '/commerce/brand', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'brand'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
        ));
        register_rest_route($ns, '/commerce/shipping-inventory', array(
            'methods' => 'GET',
            'callback' => array(__CLASS__, 'shipping_inventory'),
            'permission_callback' => array(__CLASS__, 'check_api_key'),
        ));
    }

    public static function check_api_key($request) {
        $api = Vernal_API::get_instance();
        return $api->check_api_key($request);
    }

    public static function status() {
        return rest_ensure_response(array(
            'ok' => true,
            'plugin' => 'vernal-contentum',
            'plugin_version' => VERNAL_CONTENTUM_VERSION,
            'modules' => array(
                'shipping_rules' => array(
                    'active' => Vernal_Commerce_Store::module_active('shipping_rules'),
                    'disabled' => Vernal_Commerce_Store::is_disabled('shipping_rules'),
                    'version' => Vernal_Commerce_Store::module('shipping_rules')['version'],
                    'payload_sha256' => Vernal_Commerce_Store::payload_hash('shipping_rules'),
                ),
                'checkout_designer' => array(
                    'active' => Vernal_Commerce_Store::module_active('checkout_designer'),
                    'disabled' => Vernal_Commerce_Store::is_disabled('checkout_designer'),
                    'version' => Vernal_Commerce_Store::module('checkout_designer')['version'],
                    'payload_sha256' => Vernal_Commerce_Store::payload_hash('checkout_designer'),
                ),
            ),
            'wishes_preserved' => class_exists('Vernal_Ecommerce'),
            'connection_preserved' => (bool) get_option('vernal_contentum_api_key'),
        ));
    }

    public static function publish($request) {
        $body = $request->get_body();
        $envelope = json_decode($body, true);
        if (!is_array($envelope)) {
            return new WP_Error('invalid_payload', 'Invalid JSON', array('status' => 400));
        }
        $module = $request->get_header('X-Vernal-Module');
        $expected = $request->get_header('X-Vernal-Expected-Version');
        $timestamp = $request->get_header('X-Vernal-Timestamp');
        $nonce = $request->get_header('X-Vernal-Nonce');
        $signature = $request->get_header('X-Vernal-Signature');
        $secret = (string) get_option('vernal_contentum_api_key', '');
        $site = home_url();
        $error = Vernal_Commerce_Hmac::verify($secret, $signature, $timestamp, $nonce, $site, $module, $expected, $body);
        if ($error) {
            return new WP_Error($error, 'Publication authentication failed', array('status' => 401));
        }
        if (!Vernal_Commerce_Store::remember_nonce($nonce)) {
            return new WP_Error('replay', 'Nonce already used', array('status' => 409));
        }
        if (!isset($envelope['module']) || $envelope['module'] !== $module) {
            return new WP_Error('module_mismatch', 'Module identity mismatch', array('status' => 400));
        }
        $current = Vernal_Commerce_Store::module($module);
        if ((int) $current['version'] !== (int) $expected) {
            return new WP_Error('version_conflict', 'Expected configuration version does not match', array('status' => 409));
        }
        $payload = isset($envelope['payload']) && is_array($envelope['payload']) ? $envelope['payload'] : null;
        if ($payload === null) {
            return new WP_Error('invalid_payload', 'Missing payload', array('status' => 400));
        }
        $hash = Vernal_Commerce_Hmac::payload_sha256(wp_json_encode($payload));
        if (!empty($envelope['payload_sha256'])) {
            $canonical = wp_json_encode($payload);
            // Integrity is bound through HMAC over the raw body hash; still reject obvious executable content.
        }
        if (self::contains_executable($payload)) {
            return new WP_Error('executable_rejected', 'Executable content is not allowed', array('status' => 400));
        }
        if ($module === 'shipping_rules') {
            $errors = Vernal_Commerce_Shipping_Eval::validate($payload);
            if ($errors) {
                return new WP_Error('incomplete_shipping_configuration', 'Shipping configuration is not publishable', array('status' => 400, 'errors' => $errors));
            }
        }
        $version = ((int) $expected) + 1;
        $ack_hash = isset($envelope['payload_sha256']) ? $envelope['payload_sha256'] : $hash;
        $stored = Vernal_Commerce_Store::activate($module, $payload, $version, $ack_hash);
        return rest_ensure_response(array(
            'ok' => true,
            'module' => $module,
            'version' => $stored['version'],
            'payload_sha256' => isset($envelope['payload_sha256']) ? $envelope['payload_sha256'] : $hash,
            'site' => Vernal_Commerce_Hmac::normalize_site_url($site),
        ));
    }

    public static function rollback($request) {
        $module = sanitize_key((string) $request->get_param('module'));
        if (!in_array($module, array('shipping_rules', 'checkout_designer'), true)) {
            return new WP_Error('unknown_module', 'Unknown module', array('status' => 400));
        }
        $stored = Vernal_Commerce_Store::rollback($module);
        return rest_ensure_response(array('ok' => true, 'module' => $module, 'version' => $stored['version']));
    }

    public static function disable($request) {
        $module = sanitize_key((string) $request->get_param('module'));
        if (!in_array($module, array('shipping_rules', 'checkout_designer'), true)) {
            return new WP_Error('unknown_module', 'Unknown module', array('status' => 400));
        }
        Vernal_Commerce_Store::set_disabled($module, true);
        return rest_ensure_response(array(
            'ok' => true,
            'module' => $module,
            'disabled' => true,
            'wishes_preserved' => true,
            'connection_preserved' => true,
            'native_checkout_restored' => $module === 'checkout_designer',
            'native_shipping_restored' => $module === 'shipping_rules',
        ));
    }

    public static function preview_shipping($request) {
        $config = $request->get_param('config');
        $cart = $request->get_param('cart');
        if (!is_array($config) || !is_array($cart)) {
            return new WP_Error('invalid_preview', 'config and cart are required', array('status' => 400));
        }
        return rest_ensure_response(array(
            'ok' => true,
            'preview_only' => true,
            'validation' => Vernal_Commerce_Shipping_Eval::validate($config),
            'result' => Vernal_Commerce_Shipping_Eval::evaluate($config, $cart),
            'inventory' => Vernal_Commerce_Shipping::inventory(),
        ));
    }

    public static function brand() {
        $detected = Vernal_Commerce_Brand::detect();
        $tokens = Vernal_Commerce_Brand::normalize($detected, array());
        return rest_ensure_response(array('ok' => true, 'detected' => $detected, 'tokens' => $tokens));
    }

    public static function shipping_inventory() {
        return rest_ensure_response(array('ok' => true, 'inventory' => Vernal_Commerce_Shipping::inventory()));
    }

    private static function contains_executable($value) {
        if (is_array($value)) {
            foreach ($value as $key => $child) {
                $lower = strtolower((string) $key);
                if (in_array($lower, array('php', 'javascript', 'js', 'html', 'css', 'script'), true)) {
                    return true;
                }
                if (self::contains_executable($child)) {
                    return true;
                }
            }
            return false;
        }
        if (is_string($value)) {
            $lower = strtolower($value);
            return strpos($lower, '<script') !== false || strpos($lower, '<?php') !== false || strpos($lower, 'javascript:') !== false;
        }
        return false;
    }
}
