<?php
/**
 * Vernal Commerce bootstrap. Independent of Wishes gateway registration.
 * Full plugin deactivation still unloads Wishes because this plugin provides it.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Vernal_Commerce {

    private static $instance = null;

    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $dir = VERNAL_CONTENTUM_PLUGIN_DIR . 'includes/commerce/';
        require_once $dir . 'class-vernal-commerce-hmac.php';
        require_once $dir . 'class-vernal-commerce-store.php';
        require_once $dir . 'class-vernal-commerce-shipping-eval.php';
        require_once $dir . 'class-vernal-commerce-brand.php';
        require_once $dir . 'class-vernal-commerce-shipping.php';
        require_once $dir . 'class-vernal-commerce-checkout.php';
        require_once $dir . 'class-vernal-commerce-rest.php';

        add_action('rest_api_init', array('Vernal_Commerce_Rest', 'register'));
        add_action('admin_menu', array($this, 'admin_menu'), 60);
        add_action('admin_init', array($this, 'handle_admin_disable'));

        add_action('woocommerce_shipping_init', array($this, 'shipping_init'));
        add_filter('woocommerce_shipping_methods', array('Vernal_Commerce_Shipping', 'register_method'));
        add_filter('woocommerce_cart_shipping_packages', array('Vernal_Commerce_Shipping', 'stamp_packages'), 30);
        add_filter('woocommerce_package_rates', array('Vernal_Commerce_Shipping', 'filter_rates'), 100, 2);
        add_filter('woocommerce_shipping_chosen_method', array('Vernal_Commerce_Shipping', 'choose_method'), 100, 3);

        add_filter('body_class', array('Vernal_Commerce_Checkout', 'body_class'));
        add_action('wp_enqueue_scripts', array('Vernal_Commerce_Checkout', 'enqueue'), 100);
        add_action('template_redirect', array('Vernal_Commerce_Checkout', 'maybe_redirect_blocks'), 20);
        add_filter('woocommerce_get_cart_url', array('Vernal_Commerce_Checkout', 'filter_cart_url'));
        add_filter('woocommerce_get_checkout_url', array('Vernal_Commerce_Checkout', 'filter_checkout_url'));
        add_filter('option_woocommerce_cart_page_id', array('Vernal_Commerce_Checkout', 'filter_cart_page_id'));
        add_filter('option_woocommerce_checkout_page_id', array('Vernal_Commerce_Checkout', 'filter_checkout_page_id'));
        add_filter('the_content', array('Vernal_Commerce_Checkout', 'replace_canonical_content'), 8);
        add_filter('elementor/frontend/the_content', array('Vernal_Commerce_Checkout', 'replace_canonical_content'), 8);
        add_action('woocommerce_before_cart', array('Vernal_Commerce_Checkout', 'render_cart_header'), 5);
        add_action('woocommerce_before_checkout_form', array('Vernal_Commerce_Checkout', 'render_header'), 5);
        add_action('woocommerce_after_checkout_form', array('Vernal_Commerce_Checkout', 'render_footer'), 20);
        add_action('woocommerce_review_order_before_payment', array('Vernal_Commerce_Checkout', 'payment_constraints_notice'));
        add_filter('woocommerce_cart_item_name', array('Vernal_Commerce_Checkout', 'cart_item_name'), 10, 3);
        add_action('woocommerce_before_checkout_billing_form', array('Vernal_Commerce_Checkout', 'render_contact_heading'), 5);
        add_action('woocommerce_before_checkout_billing_form', array('Vernal_Commerce_Checkout', 'render_delivery_heading'), 15);
        add_filter('woocommerce_checkout_fields', array('Vernal_Commerce_Checkout', 'order_fields'));
        add_action('woocommerce_review_order_before_payment', array('Vernal_Commerce_Checkout', 'render_payment_heading'), 5);
    }

    public function shipping_init() {
        require_once VERNAL_CONTENTUM_PLUGIN_DIR . 'includes/commerce/class-vernal-commerce-shipping-method.php';
    }

    public function admin_menu() {
        add_submenu_page(
            'vernal-contentum',
            __('Commerce', 'vernal-contentum'),
            __('Commerce', 'vernal-contentum'),
            'manage_options',
            'vernal-contentum-commerce',
            array($this, 'render_admin')
        );
    }

    public function handle_admin_disable() {
        if (!current_user_can('manage_options')) {
            return;
        }
        if (empty($_POST['vernal_commerce_disable_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['vernal_commerce_disable_nonce'])), 'vernal_commerce_disable')) {
            return;
        }
        $module = isset($_POST['module']) ? sanitize_key(wp_unslash($_POST['module'])) : '';
        if (!in_array($module, array('shipping_rules', 'checkout_designer'), true)) {
            return;
        }
        Vernal_Commerce_Store::set_disabled($module, true);
        wp_safe_redirect(admin_url('admin.php?page=vernal-contentum-commerce&disabled=' . rawurlencode($module)));
        exit;
    }

    public function render_admin() {
        if (!current_user_can('manage_options')) {
            return;
        }
        echo '<div class="wrap"><h1>' . esc_html__('Vernal Commerce', 'vernal-contentum') . '</h1>';
        echo '<p>' . esc_html__('Emergency disable turns off a Commerce module without deactivating this plugin. Wishes payments, the Vernal connection, and content publishing stay loaded.', 'vernal-contentum') . '</p>';
        echo '<p>' . esc_html__('Deactivating the entire Vernal Contentum Bridge plugin unloads Wishes, because this plugin provides that gateway.', 'vernal-contentum') . '</p>';
        foreach (array('shipping_rules' => 'Shipping Rules', 'checkout_designer' => 'Checkout Designer') as $module => $label) {
            $disabled = Vernal_Commerce_Store::is_disabled($module);
            echo '<h2>' . esc_html($label) . '</h2>';
            echo '<p>' . esc_html($disabled ? 'Disabled' : 'Enabled or unpublished') . '</p>';
            echo '<form method="post">';
            wp_nonce_field('vernal_commerce_disable', 'vernal_commerce_disable_nonce');
            echo '<input type="hidden" name="module" value="' . esc_attr($module) . '" />';
            submit_button(__('Disable module', 'vernal-contentum'), 'secondary');
            echo '</form>';
        }
        echo '</div>';
    }
}
