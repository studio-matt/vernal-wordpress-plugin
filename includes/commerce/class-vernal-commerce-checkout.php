<?php
/**
 * Classic single-page Checkout Designer. Native Woo coupons, validation, and payments.
 * Wishes gateway registration and markup are not replaced.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Vernal_Commerce_Checkout {

    public static function active() {
        if (!function_exists('is_checkout') || !is_checkout()) {
            return false;
        }
        if (self::is_blocks_checkout()) {
            return false;
        }
        return Vernal_Commerce_Store::module_active('checkout_designer');
    }

    public static function is_blocks_checkout() {
        if (!function_exists('has_block') || !function_exists('get_post')) {
            return false;
        }
        $page_id = function_exists('wc_get_page_id') ? wc_get_page_id('checkout') : 0;
        $post = $page_id ? get_post($page_id) : null;
        if ($post && has_block('woocommerce/checkout', $post)) {
            return true;
        }
        return false;
    }

    public static function body_class($classes) {
        if (self::active()) {
            $classes[] = 'vernal-commerce-checkout';
            $classes[] = 'vernal-commerce-checkout-single-page';
        }
        return $classes;
    }

    public static function enqueue() {
        if (!self::active()) {
            return;
        }
        $row = Vernal_Commerce_Store::module('checkout_designer');
        $payload = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : array();
        $tokens = Vernal_Commerce_Brand::current_tokens($payload);
        wp_enqueue_style(
            'vernal-commerce-checkout',
            VERNAL_CONTENTUM_PLUGIN_URL . 'assets/commerce/checkout.css',
            array(),
            VERNAL_CONTENTUM_VERSION
        );
        wp_add_inline_style('vernal-commerce-checkout', Vernal_Commerce_Brand::css($tokens));
        wp_enqueue_script(
            'vernal-commerce-checkout',
            VERNAL_CONTENTUM_PLUGIN_URL . 'assets/commerce/checkout.js',
            array('jquery'),
            VERNAL_CONTENTUM_VERSION,
            true
        );
        wp_localize_script('vernal-commerce-checkout', 'vernalCommerceCheckout', array(
            'couponSelector' => '#vernal-commerce-coupon',
            'preserveFields' => true,
        ));
    }

    public static function render_header() {
        if (!self::active()) {
            return;
        }
        $row = Vernal_Commerce_Store::module('checkout_designer');
        $payload = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : array();
        $title = isset($payload['header']['title']) ? (string) $payload['header']['title'] : get_bloginfo('name');
        $note = isset($payload['header']['note']) ? (string) $payload['header']['note'] : '';
        echo '<header class="vernal-commerce-header">';
        echo '<p class="vernal-commerce-header-title">' . esc_html($title) . '</p>';
        if ($note !== '') {
            echo '<p class="vernal-commerce-header-note">' . esc_html($note) . '</p>';
        }
        echo '</header>';
        echo '<div id="vernal-commerce-coupon" class="vernal-commerce-coupon">';
        echo '<label for="vernal_commerce_coupon_code">' . esc_html__('Discount code', 'vernal-contentum') . '</label>';
        echo '<input type="text" id="vernal_commerce_coupon_code" name="vernal_commerce_coupon_code" autocomplete="off" />';
        echo '<button type="button" class="button" id="vernal_commerce_apply_coupon">' . esc_html__('Apply', 'vernal-contentum') . '</button>';
        echo '</div>';
    }

    public static function render_footer() {
        if (!self::active()) {
            return;
        }
        $row = Vernal_Commerce_Store::module('checkout_designer');
        $payload = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : array();
        $text = isset($payload['footer']['text']) ? (string) $payload['footer']['text'] : '';
        echo '<footer class="vernal-commerce-footer">';
        if ($text !== '') {
            echo '<p>' . esc_html($text) . '</p>';
        }
        echo '</footer>';
    }

    public static function payment_constraints_notice() {
        if (!self::active() || !function_exists('WC') || !WC()->cart) {
            return;
        }
        $row = Vernal_Commerce_Store::module('checkout_designer');
        $payload = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : array();
        $minimum = isset($payload['payment']['minimum_notice']) ? (string) $payload['payment']['minimum_notice'] : '';
        if ($minimum !== '') {
            echo '<p class="vernal-commerce-payment-note">' . esc_html($minimum) . '</p>';
        }
    }
}
