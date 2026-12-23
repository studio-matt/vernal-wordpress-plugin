<?php
/**
 * Shipping coexistence, explicit replacement, preview, and rollback helpers.
 * Existing methods are never silently disabled.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Vernal_Commerce_Shipping {

    public static function register_method($methods) {
        $methods['vernal_commerce'] = 'Vernal_Commerce_Shipping_Method';
        return $methods;
    }

    public static function cart_from_package($package) {
        $items = array();
        $contents = isset($package['contents']) && is_array($package['contents']) ? $package['contents'] : array();
        foreach ($contents as $item) {
            $product = isset($item['data']) ? $item['data'] : null;
            $product_id = is_object($product) && method_exists($product, 'get_id') ? $product->get_id() : 0;
            $line_subtotal = isset($item['line_subtotal']) ? wc_format_decimal($item['line_subtotal'], 2) : '0.00';
            $line_total = isset($item['line_total']) ? wc_format_decimal($item['line_total'], 2) : $line_subtotal;
            $tax = isset($item['line_subtotal_tax']) ? wc_format_decimal($item['line_subtotal_tax'], 2) : '0.00';
            $class_id = is_object($product) && method_exists($product, 'get_shipping_class_id') ? $product->get_shipping_class_id() : 0;
            $cats = array();
            if ($product_id && function_exists('wc_get_product_term_ids')) {
                $cats = wc_get_product_term_ids($product_id, 'product_cat');
            }
            $items[] = array(
                'product_id' => $product_id,
                'line_subtotal' => $line_subtotal,
                'line_total_after_discount' => $line_total,
                'tax' => $tax,
                'shipping_class_id' => $class_id ? $class_id : null,
                'category_ids' => $cats,
            );
        }
        $free_coupon = false;
        if (function_exists('WC') && WC()->cart) {
            foreach (WC()->cart->get_applied_coupons() as $code) {
                $coupon = new WC_Coupon($code);
                if ($coupon->get_free_shipping()) {
                    $free_coupon = true;
                    break;
                }
            }
        }
        return array(
            'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
            'free_shipping_coupon' => $free_coupon,
            'packages' => array(
                array(
                    'id' => 'pkg',
                    'items' => $items,
                ),
            ),
        );
    }

    public static function replace_method_ids() {
        if (!Vernal_Commerce_Store::module_active('shipping_rules')) {
            return array();
        }
        $row = Vernal_Commerce_Store::module('shipping_rules');
        $config = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : array();
        return isset($config['woocommerce']['replace_method_ids']) && is_array($config['woocommerce']['replace_method_ids'])
            ? $config['woocommerce']['replace_method_ids']
            : array();
    }

    public static function rate_matches_replace($rate_id, $rate, $replace) {
        $method_id = is_object($rate) && isset($rate->method_id) ? $rate->method_id : '';
        $instance = is_object($rate) && isset($rate->instance_id) ? (string) $rate->instance_id : '';
        $candidates = array((string) $rate_id, (string) $method_id, $method_id . ':' . $instance);
        foreach ($replace as $target) {
            if (in_array((string) $target, $candidates, true)) {
                return true;
            }
        }
        return false;
    }

    public static function stamp_packages($packages) {
        if (!is_array($packages)) {
            return $packages;
        }
        $row = Vernal_Commerce_Store::module('shipping_rules');
        $stamp = implode(':', array(
            Vernal_Commerce_Store::module_active('shipping_rules') ? '1' : '0',
            isset($row['version']) ? (string) $row['version'] : '0',
            isset($row['payload_sha256']) ? (string) $row['payload_sha256'] : '',
            Vernal_Commerce_Store::is_disabled('shipping_rules') ? '1' : '0',
        ));
        foreach ($packages as $index => $package) {
            if (!is_array($package)) {
                continue;
            }
            $packages[$index]['vernal_commerce_shipping'] = $stamp;
        }
        return $packages;
    }

    public static function filter_rates($rates, $package) {
        $replace = self::replace_method_ids();
        if (!$replace) {
            return $rates;
        }
        foreach ($rates as $rate_id => $rate) {
            if (self::rate_matches_replace($rate_id, $rate, $replace)) {
                unset($rates[$rate_id]);
            }
        }
        return $rates;
    }

    /**
     * When replacement is configured, stale native selections are dropped and
     * the Vernal rate is selected unless the shopper chose a retained method.
     */
    public static function choose_method($default, $rates, $chosen_method) {
        $replace = self::replace_method_ids();
        if (!$replace || !is_array($rates) || !$rates) {
            return $default;
        }
        $vernal_id = '';
        foreach ($rates as $rate_id => $rate) {
            $method_id = is_object($rate) && isset($rate->method_id) ? $rate->method_id : '';
            if ($method_id === 'vernal_commerce' || strpos((string) $rate_id, 'vernal_commerce') === 0) {
                $vernal_id = (string) $rate_id;
                break;
            }
        }
        if ($vernal_id === '') {
            return $default;
        }
        $chosen = is_string($chosen_method) ? $chosen_method : '';
        if ($chosen === '' || !isset($rates[$chosen])) {
            return $vernal_id;
        }
        if (isset($rates[$chosen]) && self::rate_matches_replace($chosen, $rates[$chosen], $replace)) {
            return $vernal_id;
        }
        if (strpos($chosen, 'vernal_commerce') === 0) {
            return $vernal_id;
        }
        return $default;
    }

    public static function inventory() {
        $zones_out = array();
        if (!class_exists('WC_Shipping_Zones')) {
            return array('zones' => array(), 'flexible_shipping_present' => self::flexible_shipping_present());
        }
        $zones = WC_Shipping_Zones::get_zones();
        foreach ($zones as $zone) {
            $methods = array();
            foreach ($zone['shipping_methods'] as $method) {
                $methods[] = array(
                    'id' => $method->id,
                    'instance_id' => $method->instance_id,
                    'title' => $method->get_title(),
                    'enabled' => $method->enabled,
                    'plugin' => $method->id,
                );
            }
            $zones_out[] = array(
                'zone_id' => $zone['id'],
                'zone_name' => $zone['zone_name'],
                'methods' => $methods,
            );
        }
        return array(
            'zones' => $zones_out,
            'flexible_shipping_present' => self::flexible_shipping_present(),
        );
    }

    public static function flexible_shipping_present() {
        return class_exists('Flexible_Shipping') || defined('FLEXIBLE_SHIPPING_VERSION') || function_exists('flexible_shipping_init');
    }
}
