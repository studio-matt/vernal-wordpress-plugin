<?php
/**
 * Portable shipping evaluator. Must match backend app/commerce/shipping.py fixtures.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Vernal_Commerce_Shipping_Eval {

    public static function money_to_cents($value, $precision = 2) {
        if (is_bool($value) || is_array($value) || is_object($value) || $value === null) {
            return null;
        }
        $raw = trim((string) $value);
        if ($raw === '' || !preg_match('/^\d+(\.\d+)?$/', $raw)) {
            return null;
        }
        $parts = explode('.', $raw, 2);
        $whole = $parts[0];
        if (strlen($whole) > 9) {
            return null;
        }
        $frac = isset($parts[1]) ? $parts[1] : '';
        $needed = $precision + 1;
        $frac = substr(str_pad($frac, $needed, '0'), 0, $needed);
        $factor = (int) pow(10, $precision);
        $minor = ((int) $whole) * $factor + (int) substr($frac, 0, $precision);
        if ((int) $frac[$precision] >= 5) {
            $minor++;
        }
        return $minor;
    }

    public static function cents_to_money($cents, $precision = 2) {
        return number_format(((int) $cents) / pow(10, $precision), $precision, '.', '');
    }

    public static function validate($config) {
        $errors = array();
        $rules = array();
        foreach ((isset($config['rules']) && is_array($config['rules'])) ? $config['rules'] : array() as $rule) {
            if (is_array($rule) && (!array_key_exists('enabled', $rule) || $rule['enabled'])) {
                $rules[] = $rule;
            }
        }
        if (!$rules) {
            $errors[] = array('code' => 'missing_fallback', 'message' => 'At least one enabled shipping rule is required.');
            return $errors;
        }
        $parsed = array();
        foreach ($rules as $rule) {
            $rid = isset($rule['id']) ? (string) $rule['id'] : '';
            $min = self::money_to_cents(isset($rule['min']) ? $rule['min'] : '0');
            $max_raw = array_key_exists('max', $rule) ? $rule['max'] : null;
            $max = ($max_raw === null || $max_raw === '') ? null : self::money_to_cents($max_raw);
            if ($min === null || (($max_raw !== null && $max_raw !== '') && $max === null)) {
                $errors[] = array('code' => 'invalid_rate', 'message' => 'Rule ' . $rid . ' has an invalid threshold.');
                continue;
            }
            if ($max !== null && $max < $min) {
                $errors[] = array('code' => 'invalid_rate', 'message' => 'Rule ' . $rid . ' max is below min.');
                continue;
            }
            $rate_type = isset($rule['rate_type']) ? (string) $rule['rate_type'] : 'flat';
            if ($rate_type !== 'flat' && $rate_type !== 'free') {
                $errors[] = array('code' => 'invalid_rate', 'message' => 'Rule ' . $rid . ' has an unknown rate type.');
                continue;
            }
            if ($rate_type === 'flat' && self::money_to_cents(isset($rule['amount']) ? $rule['amount'] : null) === null) {
                $errors[] = array('code' => 'invalid_rate', 'message' => 'Rule ' . $rid . ' is missing a valid rate.');
                continue;
            }
            $parsed[] = array($rid, $min, $max, isset($rule['priority']) ? (int) $rule['priority'] : 0);
        }
        usort($parsed, function ($a, $b) {
            if ($a[1] === $b[1]) {
                return strcmp($a[0], $b[0]);
            }
            return ($a[1] < $b[1]) ? -1 : 1;
        });
        $count = count($parsed);
        for ($i = 0; $i < $count; $i++) {
            for ($j = $i + 1; $j < $count; $j++) {
                $left_max = $parsed[$i][2] === null ? 1000000000000 : $parsed[$i][2];
                $right_max = $parsed[$j][2] === null ? 1000000000000 : $parsed[$j][2];
                if ($parsed[$i][1] <= $right_max && $parsed[$j][1] <= $left_max) {
                    $errors[] = array(
                        'code' => 'overlapping_tiers',
                        'message' => 'Rules ' . $parsed[$i][0] . ' and ' . $parsed[$j][0] . ' overlap.',
                    );
                }
            }
        }
        if ($parsed) {
            $cursor = 0;
            foreach ($parsed as $row) {
                if ($row[1] > $cursor) {
                    $errors[] = array(
                        'code' => 'uncovered_range',
                        'message' => 'No rule covers amounts from ' . self::cents_to_money($cursor) . ' to ' . self::cents_to_money($row[1] - 1) . '.',
                    );
                }
                if ($row[2] === null) {
                    $cursor = null;
                    break;
                }
                $cursor = max($cursor, $row[2] + 1);
            }
            if ($cursor !== null) {
                $fallback = isset($config['fallback']) ? (string) $config['fallback'] : '';
                if ($fallback !== 'native_methods' && $fallback !== 'explicit_rate') {
                    $errors[] = array('code' => 'missing_fallback', 'message' => 'Open-ended amounts are uncovered and no fallback is configured.');
                } elseif ($fallback === 'native_methods') {
                    $errors[] = array(
                        'code' => 'uncovered_range',
                        'message' => 'No rule covers amounts from ' . self::cents_to_money($cursor) . ' upward.',
                    );
                }
            }
        }
        return $errors;
    }

    private static function item_excluded($rule, $item) {
        $product_id = isset($item['product_id']) ? $item['product_id'] : null;
        $exclude_products = isset($rule['exclude_product_ids']) && is_array($rule['exclude_product_ids']) ? $rule['exclude_product_ids'] : array();
        if ($product_id !== null && in_array($product_id, $exclude_products, false)) {
            return true;
        }
        $class_id = isset($item['shipping_class_id']) ? $item['shipping_class_id'] : null;
        $exclude_classes = isset($rule['exclude_shipping_class_ids']) && is_array($rule['exclude_shipping_class_ids']) ? $rule['exclude_shipping_class_ids'] : array();
        if ($class_id && in_array($class_id, $exclude_classes, false)) {
            return true;
        }
        $exclude_cats = isset($rule['exclude_category_ids']) && is_array($rule['exclude_category_ids']) ? $rule['exclude_category_ids'] : array();
        $item_cats = isset($item['category_ids']) && is_array($item['category_ids']) ? $item['category_ids'] : array();
        if ($exclude_cats && array_intersect($exclude_cats, $item_cats)) {
            return true;
        }
        return false;
    }

    private static function item_amount_cents($item, $config) {
        $basis = isset($config['calculation_basis']) ? (string) $config['calculation_basis'] : 'pretax_subtotal_before_discounts';
        $tax_flag = isset($config['tax_in_threshold']) ? (string) $config['tax_in_threshold'] : 'exclude';
        if ($basis === 'after_discounts') {
            $raw = isset($item['line_total_after_discount']) ? $item['line_total_after_discount'] : (isset($item['line_subtotal']) ? $item['line_subtotal'] : '0');
        } else {
            $raw = isset($item['line_subtotal']) ? $item['line_subtotal'] : '0';
        }
        $base = self::money_to_cents($raw);
        if ($base === null) {
            $base = 0;
        }
        if ($tax_flag === 'include') {
            $tax = self::money_to_cents(isset($item['tax']) ? $item['tax'] : '0');
            $base += ($tax === null ? 0 : $tax);
        }
        return $base;
    }

    private static function eligible_cents($items, $rule, $config) {
        $total = 0;
        foreach ($items as $item) {
            if (!is_array($item) || self::item_excluded($rule, $item)) {
                continue;
            }
            $total += self::item_amount_cents($item, $config);
        }
        return $total;
    }

    private static function match_rule($rules, $amount_cents) {
        $matched = array();
        foreach ($rules as $rule) {
            if (!is_array($rule) || (array_key_exists('enabled', $rule) && !$rule['enabled'])) {
                continue;
            }
            $min = self::money_to_cents(isset($rule['min']) ? $rule['min'] : '0');
            $max_raw = array_key_exists('max', $rule) ? $rule['max'] : null;
            $max = ($max_raw === null || $max_raw === '') ? null : self::money_to_cents($max_raw);
            if ($min === null || $amount_cents < $min) {
                continue;
            }
            if ($max !== null && $amount_cents > $max) {
                continue;
            }
            $matched[] = $rule;
        }
        if (!$matched) {
            return null;
        }
        usort($matched, function ($a, $b) {
            $pa = isset($a['priority']) ? (int) $a['priority'] : 0;
            $pb = isset($b['priority']) ? (int) $b['priority'] : 0;
            if ($pa !== $pb) {
                return ($pa > $pb) ? -1 : 1;
            }
            return strcmp(isset($a['id']) ? (string) $a['id'] : '', isset($b['id']) ? (string) $b['id'] : '');
        });
        return $matched[0];
    }

    public static function evaluate($config, $cart) {
        if (!$config || (array_key_exists('enabled', $config) && !$config['enabled'])) {
            return array('ok' => true, 'disabled' => true, 'packages' => array());
        }
        $currency = isset($config['currency']) ? (string) $config['currency'] : 'USD';
        $cart_currency = isset($cart['currency']) ? (string) $cart['currency'] : $currency;
        if ($cart_currency !== $currency) {
            return array('ok' => false, 'error' => 'currency_mismatch', 'packages' => array());
        }
        $rules = (isset($config['rules']) && is_array($config['rules'])) ? $config['rules'] : array();
        $packages_out = array();
        $packages = (isset($cart['packages']) && is_array($cart['packages'])) ? $cart['packages'] : array();
        $cart_items = array();
        foreach ($packages as $package) {
            if (!empty($package['items']) && is_array($package['items'])) {
                foreach ($package['items'] as $item) {
                    $cart_items[] = $item;
                }
            }
        }
        $scope = isset($config['threshold_scope']) ? (string) $config['threshold_scope'] : 'package';
        $free_coupon = !empty($cart['free_shipping_coupon']);
        foreach ($packages as $package) {
            $pid = isset($package['id']) ? (string) $package['id'] : '';
            $items = (!empty($package['items']) && is_array($package['items'])) ? $package['items'] : array();
            $source_items = ($scope === 'cart') ? $cart_items : $items;
            $amount = self::eligible_cents($source_items, array(), $config);
            $rule = self::match_rule($rules, $amount);
            if ($rule !== null) {
                $amount = self::eligible_cents($source_items, $rule, $config);
                $rule = self::match_rule($rules, $amount);
            }
            if ($free_coupon) {
                $packages_out[$pid] = array(
                    'matched_rule_id' => 'free_shipping_coupon',
                    'amount_cents' => 0,
                    'amount' => '0.00',
                    'method_label' => ($rule && !empty($rule['method_label'])) ? $rule['method_label'] : (isset($config['title']) ? $config['title'] : 'Shipping'),
                    'threshold_cents' => $amount,
                );
                continue;
            }
            if ($rule === null) {
                $packages_out[$pid] = array(
                    'matched_rule_id' => null,
                    'amount_cents' => null,
                    'amount' => null,
                    'fallback' => isset($config['fallback']) ? $config['fallback'] : 'native_methods',
                    'threshold_cents' => $amount,
                );
                continue;
            }
            if ((isset($rule['rate_type']) ? (string) $rule['rate_type'] : 'flat') === 'free') {
                $cents = 0;
            } else {
                $cents = self::money_to_cents(isset($rule['amount']) ? $rule['amount'] : null);
                if ($cents === null) {
                    return array('ok' => false, 'error' => 'invalid_rate', 'packages' => array());
                }
            }
            $packages_out[$pid] = array(
                'matched_rule_id' => isset($rule['id']) ? $rule['id'] : null,
                'amount_cents' => $cents,
                'amount' => self::cents_to_money($cents),
                'method_label' => !empty($rule['method_label']) ? $rule['method_label'] : (isset($config['title']) ? $config['title'] : 'Shipping'),
                'threshold_cents' => $amount,
            );
        }
        return array('ok' => true, 'packages' => $packages_out);
    }
}
