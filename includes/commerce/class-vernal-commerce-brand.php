<?php
/**
 * Brand token detection, cache, overrides, and accessible fallbacks.
 */

if (!defined('ABSPATH')) {
    exit;
}

class Vernal_Commerce_Brand {

    const CACHE = 'vernal_commerce_brand_tokens';

    public static function fallback() {
        return array(
            'color_bg' => '#ffffff',
            'color_text' => '#1a1a1a',
            'color_accent' => '#1f4b3a',
            'color_border' => '#d0d5dd',
            'color_muted' => '#475467',
            'color_error' => '#b42318',
            'font_family' => 'system-ui, -apple-system, Segoe UI, sans-serif',
            'radius' => '8px',
            'space' => '16px',
            'focus_ring' => '0 0 0 3px rgba(31, 75, 58, 0.35)',
        );
    }

    public static function detect() {
        $detected = array();
        $bg = get_theme_mod('background_color');
        if (is_string($bg) && $bg !== '') {
            $detected['color_bg'] = (strpos($bg, '#') === 0) ? $bg : '#' . $bg;
        }
        $header = get_theme_mod('header_textcolor');
        if (is_string($header) && $header !== '' && $header !== 'blank') {
            $detected['color_text'] = (strpos($header, '#') === 0) ? $header : '#' . $header;
        }
        $accent = get_theme_mod('accent_color');
        if (is_string($accent) && $accent !== '') {
            $detected['color_accent'] = (strpos($accent, '#') === 0) ? $accent : '#' . $accent;
        }
        return $detected;
    }

    public static function normalize($detected, $overrides) {
        $tokens = self::fallback();
        foreach (array($detected, $overrides) as $source) {
            if (!is_array($source)) {
                continue;
            }
            foreach ($tokens as $key => $fallback) {
                if (!isset($source[$key]) || $source[$key] === '') {
                    continue;
                }
                $value = (string) $source[$key];
                if (strpos($key, 'color_') === 0) {
                    if (preg_match('/^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $value)) {
                        $tokens[$key] = strtolower($value);
                    }
                } elseif ($key === 'font_family') {
                    if (preg_match('/^[a-zA-Z0-9 ,"\'_-]+$/', $value) && stripos($value, 'url(') === false) {
                        $tokens[$key] = $value;
                    }
                } elseif ($key === 'radius' || $key === 'space') {
                    if (preg_match('/^\d+(\.\d+)?(px|rem|em)$/', $value)) {
                        $tokens[$key] = $value;
                    }
                } elseif ($key === 'focus_ring') {
                    if (stripos($value, 'url(') === false && strpos($value, '<') === false) {
                        $tokens[$key] = $value;
                    }
                }
            }
        }
        return $tokens;
    }

    public static function current_tokens($payload = null) {
        $cached = get_option(self::CACHE, array());
        $detected = (is_array($cached) && !empty($cached['detected'])) ? $cached['detected'] : self::detect();
        $overrides = array();
        if (is_array($payload) && isset($payload['brand']['overrides']) && is_array($payload['brand']['overrides'])) {
            $overrides = $payload['brand']['overrides'];
        } elseif (is_array($payload) && isset($payload['brand_overrides']) && is_array($payload['brand_overrides'])) {
            $overrides = $payload['brand_overrides'];
        }
        $tokens = self::normalize($detected, $overrides);
        update_option(self::CACHE, array('detected' => $detected, 'tokens' => $tokens, 'cached_at' => time()), false);
        return $tokens;
    }

    public static function css($tokens) {
        $map = array(
            'color_bg' => '--vc-bg',
            'color_text' => '--vc-text',
            'color_accent' => '--vc-accent',
            'color_border' => '--vc-border',
            'color_muted' => '--vc-muted',
            'color_error' => '--vc-error',
            'font_family' => '--vc-font',
            'radius' => '--vc-radius',
            'space' => '--vc-space',
            'focus_ring' => '--vc-focus',
        );
        $css = ":root,.vernal-commerce-checkout{";
        foreach ($map as $key => $var) {
            $css .= $var . ':' . $tokens[$key] . ';';
        }
        $css .= '}';
        return $css;
    }
}
