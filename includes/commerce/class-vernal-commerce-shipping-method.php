<?php
/**
 * WooCommerce shipping adapter. Portable evaluation stays in Vernal_Commerce_Shipping_Eval.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Vernal_Commerce_Shipping_Method extends WC_Shipping_Method {

    public function __construct($instance_id = 0) {
        $this->id = 'vernal_commerce';
        $this->instance_id = absint($instance_id);
        $this->method_title = __('Vernal Commerce Shipping', 'vernal-contentum');
        $this->method_description = __('Rule-based shipping evaluated locally from published Commerce configuration.', 'vernal-contentum');
        $this->supports = array('shipping-zones', 'instance-settings');
        $this->enabled = 'yes';
        $this->title = __('Shipping', 'vernal-contentum');
        $this->init();
    }

    public function init() {
        $this->init_form_fields();
        $this->init_settings();
        add_action('woocommerce_update_options_shipping_' . $this->id, array($this, 'process_admin_options'));
    }

    public function calculate_shipping($package = array()) {
        if (!Vernal_Commerce_Store::module_active('shipping_rules')) {
            return;
        }
        $row = Vernal_Commerce_Store::module('shipping_rules');
        $config = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : array();
        $cart = Vernal_Commerce_Shipping::cart_from_package($package);
        $result = Vernal_Commerce_Shipping_Eval::evaluate($config, $cart);
        if (empty($result['ok'])) {
            return;
        }
        $pkg_id = isset($cart['packages'][0]['id']) ? $cart['packages'][0]['id'] : 'pkg';
        $evaluated = isset($result['packages'][$pkg_id]) ? $result['packages'][$pkg_id] : null;
        if (!$evaluated || $evaluated['amount'] === null) {
            return;
        }
        $amount = $evaluated['amount'];
        $label = !empty($evaluated['method_label']) ? $evaluated['method_label'] : $this->title;
        if ($amount === '0.00' || $amount === '0' || $amount === 0 || $amount === 0.0) {
            $label = __('Free shipping', 'vernal-contentum');
        }
        $this->add_rate(array(
            'id' => $this->get_rate_id(),
            'label' => $label,
            'cost' => $amount,
            'package' => $package,
        ));
    }
}
