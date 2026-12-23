<?php
/**
 * Local Commerce configuration store. Last-known-good is retained for rollback.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Vernal_Commerce_Store {

    const OPTION = 'vernal_commerce_config';
    const NONCES = 'vernal_commerce_nonces';
    const DISABLED = 'vernal_commerce_disabled_modules';

    public static function all() {
        $data = get_option(self::OPTION, array());
        return is_array($data) ? $data : array();
    }

    public static function module($module) {
        $all = self::all();
        return isset($all[$module]) && is_array($all[$module]) ? $all[$module] : array(
            'version' => 0,
            'payload' => array(),
            'last_known_good' => array(),
            'last_known_good_version' => 0,
        );
    }

    public static function is_disabled($module) {
        $disabled = get_option(self::DISABLED, array());
        return is_array($disabled) && !empty($disabled[$module]);
    }

    public static function set_disabled($module, $disabled) {
        $current = get_option(self::DISABLED, array());
        if (!is_array($current)) {
            $current = array();
        }
        if ($disabled) {
            $current[$module] = 1;
        } else {
            unset($current[$module]);
        }
        update_option(self::DISABLED, $current, false);
    }

    public static function module_active($module) {
        if (self::is_disabled($module)) {
            return false;
        }
        $row = self::module($module);
        $payload = isset($row['payload']) && is_array($row['payload']) ? $row['payload'] : array();
        return !empty($payload) && (!array_key_exists('enabled', $payload) || !empty($payload['enabled']));
    }

    public static function remember_nonce($nonce) {
        $nonce = (string) $nonce;
        if ($nonce === '') {
            return false;
        }
        $store = get_option(self::NONCES, array());
        if (!is_array($store)) {
            $store = array();
        }
        $now = time();
        foreach ($store as $key => $ts) {
            if (($now - (int) $ts) > 86400) {
                unset($store[$key]);
            }
        }
        if (isset($store[$nonce])) {
            update_option(self::NONCES, $store, false);
            return false;
        }
        $store[$nonce] = $now;
        update_option(self::NONCES, $store, false);
        return true;
    }

    public static function activate($module, $payload, $version) {
        $all = self::all();
        $previous = isset($all[$module]) && is_array($all[$module]) ? $all[$module] : array();
        $all[$module] = array(
            'version' => (int) $version,
            'payload' => $payload,
            'last_known_good' => $payload,
            'last_known_good_version' => (int) $version,
            'previous' => isset($previous['payload']) ? $previous['payload'] : array(),
            'previous_version' => isset($previous['version']) ? (int) $previous['version'] : 0,
            'activated_at' => time(),
        );
        update_option(self::OPTION, $all, false);
        self::set_disabled($module, false);
        return $all[$module];
    }

    public static function rollback($module) {
        $all = self::all();
        $row = isset($all[$module]) && is_array($all[$module]) ? $all[$module] : array();
        $payload = isset($row['previous']) && is_array($row['previous']) ? $row['previous'] : (isset($row['last_known_good']) ? $row['last_known_good'] : array());
        $version = isset($row['previous_version']) ? (int) $row['previous_version'] : (isset($row['last_known_good_version']) ? (int) $row['last_known_good_version'] : 0);
        $all[$module] = array(
            'version' => $version,
            'payload' => $payload,
            'last_known_good' => $payload,
            'last_known_good_version' => $version,
            'previous' => isset($row['payload']) ? $row['payload'] : array(),
            'previous_version' => isset($row['version']) ? (int) $row['version'] : 0,
            'activated_at' => time(),
        );
        update_option(self::OPTION, $all, false);
        return $all[$module];
    }
}
