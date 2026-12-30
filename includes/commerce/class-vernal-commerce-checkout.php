<?php
/**
 * Classic cart and checkout designer. Native Woo coupons, validation, and payments.
 * Wishes gateway registration and markup are not replaced.
 * Canonical shopper URLs are /cart and /checkout. The -2 pages redirect there.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Vernal_Commerce_Checkout {

    public static function module_on() {
        return Vernal_Commerce_Store::module_active('checkout_designer');
    }

    public static function active() {
        if (!function_exists('is_checkout') || !is_checkout()) {
            return false;
        }
        if (function_exists('is_order_received_page') && is_order_received_page()) {
            return false;
        }
        if (self::is_blocks_checkout() && !self::canonical_takeover('checkout')) {
            return false;
        }
        return self::module_on();
    }

    public static function cart_active() {
        if (!function_exists('is_cart') || !is_cart()) {
            if (!self::canonical_takeover('cart')) {
                return false;
            }
        }
        if (self::is_blocks_cart() && !self::canonical_takeover('cart')) {
            return false;
        }
        return self::module_on();
    }

    public static function surface_active() {
        return self::active() || self::cart_active();
    }

    public static function is_blocks_checkout() {
        return self::current_page_has_block('woocommerce/checkout');
    }

    public static function is_blocks_cart() {
        return self::current_page_has_block('woocommerce/cart');
    }

    private static function current_page_has_block($block) {
        if (!function_exists('has_block') || !function_exists('get_post')) {
            return false;
        }
        $post = get_post();
        return $post && has_block($block, $post);
    }

    public static function canonical_page($kind) {
        $slug = $kind === 'checkout' ? 'checkout' : 'cart';
        $page = get_page_by_path($slug);
        return ($page && $page->post_status === 'publish') ? $page : null;
    }

    public static function canonical_takeover($kind) {
        if (!self::module_on()) {
            return false;
        }
        $page = self::canonical_page($kind);
        if (!$page) {
            return false;
        }
        $current_id = (int) get_queried_object_id();
        return $current_id === (int) $page->ID;
    }

    public static function canonical_cart_url() {
        $page = self::canonical_page('cart');
        return $page ? get_permalink($page) : self::classic_cart_url();
    }

    public static function canonical_checkout_url() {
        $page = self::canonical_page('checkout');
        return $page ? get_permalink($page) : self::classic_checkout_url();
    }

    public static function classic_cart_url() {
        return self::classic_page_url('cart', 'woocommerce/cart', 'woocommerce_cart', 'woocommerce_cart_page_id');
    }

    public static function classic_checkout_url() {
        return self::classic_page_url('checkout', 'woocommerce/checkout', 'woocommerce_checkout', 'woocommerce_checkout_page_id');
    }

    public static function filter_cart_page_id($page_id) {
        if (is_admin() || !self::module_on()) {
            return $page_id;
        }
        $page = self::canonical_page('cart');
        return $page ? (int) $page->ID : $page_id;
    }

    public static function filter_checkout_page_id($page_id) {
        if (is_admin() || !self::module_on()) {
            return $page_id;
        }
        $page = self::canonical_page('checkout');
        return $page ? (int) $page->ID : $page_id;
    }

    public static function replace_canonical_content($content) {
        if (!self::module_on() || is_admin()) {
            return $content;
        }
        if (function_exists('is_order_received_page') && is_order_received_page()) {
            return $content;
        }
        if (function_exists('is_wc_endpoint_url') && is_wc_endpoint_url()) {
            return $content;
        }
        $kind = '';
        if (self::canonical_takeover('cart')) {
            $kind = 'cart';
        } elseif (self::canonical_takeover('checkout')) {
            $kind = 'checkout';
        }
        if ($kind === '') {
            return $content;
        }
        if (!self::is_canonical_content_render($content, $kind)) {
            return $content;
        }
        static $replaced = array();
        if (!empty($replaced[$kind])) {
            return self::content_has_shop_surface($content, $kind) ? '' : $content;
        }
        $replaced[$kind] = true;
        return $kind === 'cart' ? do_shortcode('[woocommerce_cart]') : do_shortcode('[woocommerce_checkout]');
    }

    private static function is_canonical_content_render($content, $kind) {
        if (in_the_loop() && is_main_query()) {
            return true;
        }
        return function_exists('doing_filter')
            && doing_filter('elementor/frontend/the_content')
            && self::content_has_shop_surface($content, $kind);
    }

    private static function content_has_shop_surface($content, $kind) {
        $content = (string) $content;
        if ($kind === 'checkout') {
            return strpos($content, 'woocommerce/checkout') !== false
                || strpos($content, 'wp-block-woocommerce-checkout') !== false
                || strpos($content, '[woocommerce_checkout') !== false;
        }
        return strpos($content, 'woocommerce/cart') !== false
            || strpos($content, 'wp-block-woocommerce-cart') !== false
            || strpos($content, '[woocommerce_cart') !== false;
    }

    private static function classic_page_url($kind, $block, $shortcode, $option) {
        $cache_key = 'vernal_commerce_classic_v2_' . $kind;
        $cached = get_transient($cache_key);
        if (is_string($cached)) {
            return $cached;
        }
        $url = '';
        $page_id = (int) get_option($option);
        $assigned = $page_id ? get_post($page_id) : null;
        if ($assigned && $assigned->post_status === 'publish' && !has_block($block, $assigned)) {
            $url = get_permalink($assigned);
        } else {
            $pages = get_posts(array(
                'post_type' => 'page',
                'post_status' => 'publish',
                'numberposts' => 100,
            ));
            foreach ($pages as $page) {
                if (has_block($block, $page)) {
                    continue;
                }
                if (has_shortcode($page->post_content, $shortcode) || strpos($page->post_content, '[' . $shortcode) !== false) {
                    $url = get_permalink($page);
                    break;
                }
            }
        }
        $url = is_string($url) ? $url : '';
        set_transient($cache_key, $url, HOUR_IN_SECONDS);
        return $url;
    }

    public static function filter_cart_url($url) {
        if (!self::module_on()) {
            return $url;
        }
        $classic = self::canonical_cart_url();
        return $classic !== '' ? $classic : $url;
    }

    public static function filter_checkout_url($url) {
        if (!self::module_on()) {
            return $url;
        }
        $classic = self::canonical_checkout_url();
        return $classic !== '' ? $classic : $url;
    }

    public static function maybe_redirect_blocks() {
        if (is_admin() || wp_doing_ajax() || !self::module_on()) {
            return;
        }
        if (function_exists('is_order_received_page') && is_order_received_page()) {
            return;
        }
        $slug = (string) get_post_field('post_name', get_queried_object_id());
        $target = '';
        if ($slug === 'cart-2' || (self::is_blocks_cart() && !self::canonical_takeover('cart'))) {
            $target = self::canonical_cart_url();
        } elseif ($slug === 'checkout-2' || (self::is_blocks_checkout() && !self::canonical_takeover('checkout'))) {
            $target = self::canonical_checkout_url();
        }
        if ($target === '') {
            return;
        }
        $current = home_url(add_query_arg(array()));
        if (untrailingslashit(strtok($current, '?')) === untrailingslashit($target)) {
            return;
        }
        wp_safe_redirect($target, 302);
        exit;
    }

    public static function body_class($classes) {
        if (self::active()) {
            $classes[] = 'vernal-commerce-checkout';
            $classes[] = 'vernal-commerce-checkout-single-page';
        }
        if (self::cart_active()) {
            $classes[] = 'vernal-commerce-checkout';
            $classes[] = 'vernal-commerce-cart';
        }
        return $classes;
    }

    public static function enqueue() {
        if (!self::surface_active()) {
            return;
        }
        $row = Vernal_Commerce_Store::module('checkout_designer');
        $payload = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : array();
        $tokens = Vernal_Commerce_Brand::current_tokens($payload);
        $css_path = VERNAL_CONTENTUM_PLUGIN_DIR . 'assets/commerce/checkout.css';
        $js_path = VERNAL_CONTENTUM_PLUGIN_DIR . 'assets/commerce/checkout.js';
        wp_enqueue_style(
            'vernal-commerce-checkout',
            VERNAL_CONTENTUM_PLUGIN_URL . 'assets/commerce/checkout.css',
            array(),
            VERNAL_CONTENTUM_VERSION . '.' . (file_exists($css_path) ? (string) filemtime($css_path) : '0')
        );
        wp_add_inline_style('vernal-commerce-checkout', Vernal_Commerce_Brand::css($tokens));
        wp_enqueue_script(
            'vernal-commerce-checkout',
            VERNAL_CONTENTUM_PLUGIN_URL . 'assets/commerce/checkout.js',
            array('jquery'),
            VERNAL_CONTENTUM_VERSION . '.' . (file_exists($js_path) ? (string) filemtime($js_path) : '0'),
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
        echo '<header class="vernal-commerce-header">';
        echo self::page_title_html('Checkout');
        echo '</header>';
        echo '<div id="vernal-commerce-coupon" class="vernal-commerce-coupon">';
        echo '<label for="vernal_commerce_coupon_code">' . esc_html__('Discount code', 'vernal-contentum') . '</label>';
        echo '<input type="text" id="vernal_commerce_coupon_code" name="vernal_commerce_coupon_code" autocomplete="off" />';
        echo '<button type="button" class="button" id="vernal_commerce_apply_coupon">' . esc_html__('Apply', 'vernal-contentum') . '</button>';
        echo '</div>';
        echo '<button type="button" class="vernal-commerce-summary-toggle" id="vernal-commerce-summary-toggle" aria-expanded="false" aria-controls="order_review">';
        echo '<span>' . esc_html__('Show order summary', 'vernal-contentum') . '</span>';
        echo '<span class="vernal-commerce-summary-total"></span>';
        echo '</button>';
    }

    public static function render_cart_header() {
        if (!self::cart_active()) {
            return;
        }
        echo '<header class="vernal-commerce-header">';
        echo self::page_title_html('Cart');
        echo '</header>';
    }

    private static function page_title_html($second) {
        return '<h1 class="vernal-commerce-header-title"><span class="irreverentBlue">Irreverent</span> <span class="irreverentOrange">' . esc_html($second) . '</span></h1>';
    }

    public static function render_contact_heading() {
        if (!self::active()) {
            return;
        }
        echo '<h2 class="vernal-commerce-section">' . esc_html__('Contact', 'vernal-contentum') . '</h2>';
    }

    public static function render_delivery_heading() {
        if (!self::active()) {
            return;
        }
        echo '<h2 class="vernal-commerce-section vernal-commerce-section-delivery">' . esc_html__('Delivery', 'vernal-contentum') . '</h2>';
    }

    public static function order_fields($fields) {
        if (!self::active() || empty($fields['billing']) || !is_array($fields['billing'])) {
            return $fields;
        }
        $priorities = array(
            'billing_email' => 5,
            'billing_phone' => 6,
            'billing_first_name' => 20,
            'billing_last_name' => 21,
            'billing_country' => 30,
            'billing_address_1' => 40,
            'billing_address_2' => 50,
            'billing_city' => 60,
            'billing_state' => 70,
            'billing_postcode' => 80,
        );
        foreach ($priorities as $key => $priority) {
            if (isset($fields['billing'][$key])) {
                $fields['billing'][$key]['priority'] = $priority;
            }
        }
        return $fields;
    }

    public static function render_payment_heading() {
        if (!self::active()) {
            return;
        }
        echo '<h2 class="vernal-commerce-section">' . esc_html__('Payment', 'vernal-contentum') . '</h2>';
    }

    public static function cart_item_name($name, $cart_item, $cart_item_key) {
        if (!self::active() || empty($cart_item['data']) || !is_object($cart_item['data']) || !method_exists($cart_item['data'], 'get_image')) {
            return $name;
        }
        $image = $cart_item['data']->get_image(array(56, 56), array('class' => 'vernal-commerce-thumb'));
        return '<span class="vernal-commerce-item">' . $image . '<span class="vernal-commerce-item-name">' . $name . '</span></span>';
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
