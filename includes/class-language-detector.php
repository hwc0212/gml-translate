<?php
/**
 * GML Language Detector — Automatic user language detection & redirect
 *
 * Detects the visitor's preferred language from:
 *  1. Cookie (returning visitor preference)
 *  2. Browser Accept-Language header
 *
 * On first visit to the homepage (no language prefix), redirects to the
 * best matching enabled language. Stores preference in a cookie so
 * subsequent visits respect the user's choice.
 *
 * @package GML_Translate
 * @since 2.8.0
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GML_Language_Detector {

    const COOKIE_NAME   = 'gml_preferred_lang';
    const COOKIE_EXPIRY = 365 * DAY_IN_SECONDS;

    /** @var bool Whether auto-redirect is enabled */
    private $auto_redirect;

    /** @var string[] Enabled target language codes */
    private $enabled_langs = [];

    /** @var string Source language code */
    private $source_lang;

    public function __construct() {
        $this->auto_redirect = (bool) get_option( 'gml_auto_detect_language', false );
        $this->source_lang   = GML_Language_Utils::normalize_code( get_option( 'gml_source_lang', 'en' ) );
        $this->enabled_langs = GML_Language_Utils::enabled_target_codes();

        // Only auto-detection reads the preference. A needless Set-Cookie
        // makes an otherwise public response unshareable.
        if ( $this->auto_redirect ) {
            add_action( 'template_redirect', [ $this, 'set_language_cookie' ], 0 );
            add_action( 'template_redirect', [ $this, 'maybe_redirect' ], 0 );
        }
    }

    /**
     * Set a cookie recording the user's current language preference.
     * Preserve the existing one-year expiry unless the choice changes.
     */
    public function set_language_cookie() {
        $current_lang = $this->get_url_language();
        if ( $current_lang && ( $_COOKIE[ self::COOKIE_NAME ] ?? '' ) !== $current_lang ) {
            $this->set_cookie( $current_lang );
        }
    }

    /**
     * Redirect first-time visitors to their preferred language.
     *
     * Only redirects if:
     *  - Request is the homepage (no language prefix, path is /)
     *  - No gml_preferred_lang cookie exists (first visit)
     *  - Detected language differs from source language
     *  - Detected language is an enabled target language
     *  - Not a bot/crawler (they should see the canonical source page)
     */
    public function maybe_redirect() {
        // A query can select a different document or carry attribution. Never
        // discard it, forward it to another origin, or turn a POST into a GET.
        $uri = (string) ( $_SERVER['REQUEST_URI'] ?? '' );
        if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'GET' || $uri === '' || strpos( $uri, '?' ) !== false ) {
            return;
        }
        $home_path = GML_URL_Helper::get_home_path();
        if ( ( $uri !== $home_path && $uri !== $home_path . '/' ) || ! is_front_page() ) {
            return;
        }

        // Don't redirect if cookie already set (returning visitor made a choice)
        if ( isset( $_COOKIE[ self::COOKIE_NAME ] ) ) {
            return;
        }

        // Don't redirect bots
        if ( $this->is_bot() ) {
            return;
        }

        // Don't redirect admin/ajax/cron
        if ( is_admin() || wp_doing_ajax() || ( defined( 'DOING_CRON' ) && DOING_CRON ) ) {
            return;
        }

        $detected = $this->detect_browser_language();
        if ( ! $detected || $detected === $this->source_lang ) {
            // Set cookie to source lang so we don't re-detect next time
            $this->set_cookie( $this->source_lang );
            return;
        }

        // Redirect to detected language homepage
        $redirect_url = class_exists( 'GML_URL_Helper' )
            ? GML_URL_Helper::get_language_url(
                home_url( '/' ),
                $detected,
                $this->source_lang,
                class_exists( 'GML_Language_Utils' ) ? GML_Language_Utils::local_configured_codes( true, false ) : $this->enabled_langs
            )
            : home_url( '/' . $detected . '/' );
        if ( ! $redirect_url || ! wp_redirect( $redirect_url, 302 ) ) return;
        $this->set_cookie( $detected );
        exit;
    }

    /**
     * Detect the best matching language from the Accept-Language header.
     *
     * Parses the header (e.g. "zh-CN,zh;q=0.9,en;q=0.8") and returns
     * the highest-priority language code that matches an enabled language.
     *
     * @return string|null Language code or null if no match
     */
    public function detect_browser_language() {
        $header = $_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '';
        if ( empty( $header ) ) {
            return null;
        }

        $languages = $this->parse_accept_language( $header );

        // Compare the source as well: an English-first visitor may also
        // accept French, without preferring it to the current English page.
        foreach ( $languages as $lang_code => $quality ) {
            if ( $quality <= 0 ) continue;
            $base = explode( '-', $lang_code, 2 )[0];
            foreach ( array_unique( [ $lang_code, $base ] ) as $code ) {
                if ( isset( $languages[ $code ] ) && $languages[ $code ] <= 0 ) continue;
                if ( $code === $this->source_lang || in_array( $code, $this->enabled_langs, true ) ) return $code;
            }
        }

        return null;
    }

    /**
     * Parse Accept-Language header into sorted array.
     *
     * @param string $header Raw Accept-Language header value
     * @return array [ lang_code => quality ] sorted by quality descending
     */
    private function parse_accept_language( $header ) {
        $languages = [];
        $parts = explode( ',', $header );

        foreach ( $parts as $part ) {
            $part = trim( $part );
            if ( empty( $part ) ) continue;

            if ( ! preg_match( '/^([a-z]{2,3}(?:-[a-z0-9]{1,8})*)(?:\s*;\s*q\s*=\s*(0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?))?$/iD', $part, $match ) ) continue;
            $code = strtolower( $match[1] );
            $quality = isset( $match[2] ) ? (float) $match[2] : 1.0;
            $languages[ $code ] = max( $quality, $languages[ $code ] ?? 0.0 );
        }

        arsort( $languages );
        return $languages;
    }

    /**
     * Get the current language from URL prefix.
     */
    private function get_url_language() {
        $path = strtok( $_SERVER['REQUEST_URI'] ?? '', '?' );
        if ( class_exists( 'GML_Language_Utils' ) ) {
            return GML_Language_Utils::detect_prefix_from_path( $path, true ) ?: null;
        }
        if ( preg_match( '#^/([a-z]{2})(/|$)#', $path, $m ) ) {
            if ( in_array( $m[1], $this->enabled_langs, true ) ) {
                return $m[1];
            }
        }
        return null;
    }

    private function set_cookie( $lang ) {
        if ( headers_sent() ) return;
        setcookie( self::COOKIE_NAME, $lang, time() + self::COOKIE_EXPIRY, '/', '', is_ssl(), false );
    }

    /**
     * Basic bot detection via User-Agent.
     */
    private function is_bot() {
        $ua = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $bots = [ 'googlebot', 'bingbot', 'yandexbot', 'baiduspider', 'facebookexternalhit',
                  'twitterbot', 'rogerbot', 'linkedinbot', 'embedly', 'slurp', 'duckduckbot',
                  'semrushbot', 'ahrefsbot', 'mj12bot', 'dotbot', 'petalbot', 'bytespider' ];
        $ua_lower = strtolower( $ua );
        foreach ( $bots as $bot ) {
            if ( strpos( $ua_lower, $bot ) !== false ) {
                return true;
            }
        }
        return false;
    }
}
