<?php
/**
 * Portable shipping evaluator fixture tests. No WooCommerce runtime.
 * Run: /opt/homebrew/opt/php/bin/php tests/test_commerce_shipping_eval.php
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', __DIR__);
}

require_once dirname(__DIR__) . '/includes/commerce/class-vernal-commerce-shipping-eval.php';

function assert_true($cond, $msg) {
    if (!$cond) {
        fwrite(STDERR, "FAIL: $msg\n");
        exit(1);
    }
    echo "OK: $msg\n";
}

$fixture = json_decode(file_get_contents(__DIR__ . '/fixtures/shipping_vectors.json'), true);
assert_true(is_array($fixture), 'fixture loads');

assert_true(Vernal_Commerce_Shipping_Eval::money_to_cents('49.985') === 4999, 'half-up rounding to cents');
assert_true(Vernal_Commerce_Shipping_Eval::money_to_cents('10.004') === 1000, 'below half stays');
assert_true(Vernal_Commerce_Shipping_Eval::cents_to_money(599) === '5.99', 'cents to money');

foreach ($fixture['cases'] as $case) {
    $config = $fixture['config'];
    if (!empty($case['config_overlay']) && is_array($case['config_overlay'])) {
        $config = array_merge($config, $case['config_overlay']);
        if (isset($case['config_overlay']['rules'])) {
            $config['rules'] = $case['config_overlay']['rules'];
        }
    }
    $result = Vernal_Commerce_Shipping_Eval::evaluate($config, $case['cart']);
    assert_true(!empty($result['ok']) === !empty($case['expect']['ok']), $case['id'] . ' ok flag');
    foreach ($case['expect']['packages'] as $pid => $expect) {
        $got = $result['packages'][$pid];
        foreach ($expect as $key => $value) {
            assert_true($got[$key] == $value, $case['id'] . ' ' . $pid . ' ' . $key);
        }
    }
}

foreach ($fixture['validation_cases'] as $case) {
    $errors = Vernal_Commerce_Shipping_Eval::validate($case['config']);
    $codes = array();
    foreach ($errors as $error) {
        $codes[] = $error['code'];
    }
    foreach ($case['expect_codes'] as $code) {
        assert_true(in_array($code, $codes, true), $case['id'] . ' reports ' . $code);
    }
}

echo "ALL PASS\n";
