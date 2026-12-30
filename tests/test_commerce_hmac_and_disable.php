<?php
/**
 * HMAC publication and independent module-disable contracts.
 * Run: /opt/homebrew/opt/php/bin/php tests/test_commerce_hmac_and_disable.php
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}

require_once dirname(__DIR__) . '/includes/commerce/class-vernal-commerce-hmac.php';

function assert_true($cond, $msg) {
    if (!$cond) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
    echo "OK: $msg\n";
}

$secret = 'vc_' . str_repeat('a', 64);
$body = '{"schema":"vernal.commerce.config.v1"}';
$ts = (string) time();
$nonce = 'nonce-1';
$sig = Vernal_Commerce_Hmac::sign($secret, $ts, $nonce, 'https://Example.com/shop', 'shipping_rules', 0, $body);
assert_true(Vernal_Commerce_Hmac::verify($secret, $sig, $ts, $nonce, 'https://example.com', 'shipping_rules', 0, $body) === null, 'valid hmac verifies');
assert_true(Vernal_Commerce_Hmac::verify($secret, 'deadbeef', $ts, $nonce, 'https://example.com', 'shipping_rules', 0, $body) === 'invalid_signature', 'bad signature rejected');
assert_true(Vernal_Commerce_Hmac::verify($secret, $sig, (string) (time() - 1000), $nonce, 'https://example.com', 'shipping_rules', 0, $body) === 'stale_timestamp', 'stale timestamp rejected');
assert_true(hash('sha256', $body) !== $sig, 'payload hash is not the signature');
assert_true(Vernal_Commerce_Hmac::normalize_site_url('http://127.0.0.1:8088') === 'http://127.0.0.1:8088', 'non-default port is preserved in site binding');
$port_sig = Vernal_Commerce_Hmac::sign($secret, $ts, $nonce, 'http://127.0.0.1:8088', 'shipping_rules', 0, $body);
assert_true(Vernal_Commerce_Hmac::verify($secret, $port_sig, $ts, $nonce, 'http://127.0.0.1:8088', 'shipping_rules', 0, $body) === null, 'port-bound hmac verifies');
assert_true(Vernal_Commerce_Hmac::verify($secret, $port_sig, $ts, $nonce, 'http://127.0.0.1', 'shipping_rules', 0, $body) === 'invalid_signature', 'missing port fails site binding');

$bootstrap = file_get_contents(dirname(__DIR__) . '/includes/commerce/class-vernal-commerce.php');
$ecommerce = file_get_contents(dirname(__DIR__) . '/includes/class-vernal-ecommerce.php');
$main = file_get_contents(dirname(__DIR__) . '/vernal-contentum.php');
assert_true(strpos($bootstrap, 'Wishes payments') !== false, 'admin copy states Wishes stays loaded on module disable');
assert_true(strpos($bootstrap, 'Deactivating the entire Vernal Contentum Bridge plugin unloads Wishes') !== false, 'full plugin deactivation documented accurately');
assert_true(strpos($ecommerce, "require_once VERNAL_CONTENTUM_PLUGIN_DIR . 'includes/class-vernal-wishes-gateway.php'") !== false, 'Wishes gateway still loaded by Ecommerce');
assert_true(strpos($main, 'class-vernal-ecommerce.php') !== false, 'Ecommerce remains in plugin bootstrap');
assert_true(strpos($main, 'class-vernal-commerce.php') !== false, 'Commerce bootstrap is additive');
assert_true(strpos($main, 'Plugin Name: Vernal Contentum Bridge') !== false, 'plugin is not renamed');

$css = file_get_contents(dirname(__DIR__) . '/assets/commerce/checkout.css');
$js = file_get_contents(dirname(__DIR__) . '/assets/commerce/checkout.js');
assert_true(strlen($css) < 20000, 'checkout css within 20KB budget');
assert_true(strlen($js) < 15000, 'checkout js within 15KB budget');
assert_true(strpos($css, 'vernal-commerce-coupon') !== false, 'coupon field styled for mobile discovery');
assert_true(strpos($css, 'display: grid !important') !== false, 'checkout grid beats theme inline-block');
assert_true(strpos($css, 'minmax(320px, 1fr)') !== false, 'desktop checkout uses two equal columns');
assert_true(strpos($css, 'body.vernal-commerce-cart .woocommerce') !== false, 'classic cart uses the commerce two-column layout');
assert_true(strpos($js, 'placeContactAndDelivery') !== false, 'delivery heading is placed above name fields');
$checkout = file_get_contents(dirname(__DIR__) . '/includes/commerce/class-vernal-commerce-checkout.php');
assert_true(strpos($checkout, 'function cart_active') !== false, 'designer activates on classic cart');
assert_true(strpos($checkout, 'maybe_redirect_blocks') !== false, 'legacy cart and checkout URLs redirect to the canonical pages');
assert_true(strpos($checkout, 'Irreverent') !== false && strpos($checkout, 'irreverentBlue') !== false, 'page titles use the two brand colors');
assert_true(strpos($css, 'body.vernal-commerce-cart .quantity .plus') !== false, 'cart quantity steppers stay compact');
assert_true(strpos($bootstrap, 'woocommerce_before_cart') !== false, 'cart header is rendered on the classic cart');
assert_true(strpos($bootstrap, 'replace_canonical_content') !== false, 'canonical cart and checkout pages render the classic shortcodes');
assert_true(strpos($bootstrap, 'elementor/frontend/the_content') !== false, 'Elementor cart and checkout pages also take the classic shortcodes');
assert_true(strpos($checkout, 'static $replaced') !== false, 'canonical shortcodes render once even if content is filtered twice');
assert_true(strpos($checkout, 'in_the_loop() && is_main_query()') !== false, 'header the_content calls do not take over cart or checkout');
assert_true(strpos($checkout, 'content_has_shop_surface') !== false, 'Elementor takeover only replaces cart and checkout page content');
assert_true(strpos($css, 'body.vernal-commerce-cart #coupon_code') !== false, 'cart coupon field matches the apply button height');
assert_true(strpos($css, 'padding-left: 18px') !== false, 'cart price and quantity columns keep a gap');
assert_true(strpos($css, 'body.vernal-commerce-cart .wp-block-woocommerce-cart') !== false, 'leftover cart blocks stay hidden after takeover');
assert_true(strpos($css, 'table-layout: fixed') !== false, 'cart table stays inside the left column');
assert_true(strpos($css, 'flex-wrap: nowrap') !== false, 'cart coupon field and button stay on one row');
assert_true(strpos($js, 'placeCartUpdateButton') !== false, 'coupon row is moved outside the cart table');
assert_true(strpos($js, '$table.after($coupon)') !== false, 'coupon row sits below the cart table');

echo "ALL PASS\n";
