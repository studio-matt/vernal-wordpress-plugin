<?php
/**
 * HMAC-SHA256 publication verification. Payload hash alone is not authentication.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Vernal_Commerce_Hmac {

    const MAX_SKEW = 300;

    public static function normalize_site_url($site_url) {
        $raw = trim((string) $site_url);
        if ($raw === '') {
            return '';
        }
        if (strpos($raw, '://') === false) {
            $raw = 'https://' . $raw;
        }
        $parts = function_exists('wp_parse_url') ? wp_parse_url($raw) : parse_url($raw);
        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : 'https';
        $host = isset($parts['host']) ? strtolower($parts['host']) : '';
        $host = rtrim($host, '.');
        if (!empty($parts['port'])) {
            $host .= ':' . (int) $parts['port'];
        }
        return $scheme . '://' . $host;
    }

    public static function payload_sha256($body) {
        return hash('sha256', (string) $body);
    }

    public static function canonical_message($timestamp, $nonce, $site_url, $module, $expected_version, $body) {
        return implode('.', array(
            (string) $timestamp,
            (string) $nonce,
            self::normalize_site_url($site_url),
            (string) $module,
            (string) ((int) $expected_version),
            self::payload_sha256($body),
        ));
    }

    public static function sign($secret, $timestamp, $nonce, $site_url, $module, $expected_version, $body) {
        $message = self::canonical_message($timestamp, $nonce, $site_url, $module, $expected_version, $body);
        return hash_hmac('sha256', $message, (string) $secret);
    }

    public static function verify($secret, $signature, $timestamp, $nonce, $site_url, $module, $expected_version, $body, $now = null) {
        if ($secret === '' || $signature === '' || $nonce === '' || $timestamp === '') {
            return 'missing_signature';
        }
        if (!ctype_digit((string) $timestamp)) {
            return 'invalid_timestamp';
        }
        $current = $now === null ? time() : (int) $now;
        if (abs($current - (int) $timestamp) > self::MAX_SKEW) {
            return 'stale_timestamp';
        }
        $expected = self::sign($secret, $timestamp, $nonce, $site_url, $module, $expected_version, $body);
        if (!hash_equals($expected, (string) $signature)) {
            return 'invalid_signature';
        }
        return null;
    }
}
