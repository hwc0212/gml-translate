<?php
/**
 * GML SEO Router — language prefix URL handling
 *
 * Architecture (correct approach):
 *   1. Hook into 'request' filter (fires after WP parses the URL, before query runs).
 *      Strip the language prefix from the parsed query vars so WordPress serves
 *      the correct content as if the URL had no prefix.
 *   2. Use .htaccess / rewrite rules to pass /ru/some-path/ to WordPress as
 *      /some-path/?gml_lang=ru — WordPress never sees the /ru/ prefix.
 *
 * This is the same approach used by WPML and Polylang:
 *   - They hook 'request' to strip the language slug from query vars
 *   - They do NOT manually manipulate $wp_query after the fact
 *
 * @package GML_Translate
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

require_once __DIR__ . '/vendor/gml-translation-core/src/class-translation-rewrite.php';

class GML_SEO_Router {

    /** @var string[] Enabled target language codes */
    private $languages = [];

    public function __construct() {
        GML_Translation_Rewrite::register_hooks();
        $this->languages = $this->get_enabled_languages();

        add_action( 'init',           [ $this, 'add_rewrite_rules' ] );
        add_filter( 'query_vars',     [ $this, 'add_query_vars' ] );
        // 'request' fires after WP parses the URL but before WP_Query runs.
        // This is the correct hook to modify what content WordPress serves.
        add_filter( 'request',        [ $this, 'filter_request' ] );
        // Prevent WordPress canonical redirect from sending /ru/ → /
        add_filter( 'redirect_canonical', [ $this, 'prevent_canonical_redirect' ], 10, 2 );
        // Prevent old-slug redirect from stripping the language prefix
        add_filter( 'old_slug_redirect_url', [ $this, 'prevent_canonical_redirect' ], 10, 1 );
        // Ensure WordPress 'wp_redirect' preserves language prefix
        add_filter( 'wp_redirect', [ $this, 'preserve_lang_in_redirect' ], 10, 2 );
    }

    // ── Rewrite rules ─────────────────────────────────────────────────────────

    public function add_rewrite_rules() {
        GML_Translation_Rewrite::register();
    }

    public function add_query_vars( $vars ) {
        $vars[] = 'gml_lang';
        $vars[] = 'gml_path';
        return $vars;
    }

    // ── Request filter ────────────────────────────────────────────────────────

    /**
     * Fires after WordPress parses the URL into query vars, before WP_Query runs.
     *
     * When WordPress sees /ru/about/, our rewrite rule gives it:
     *   gml_lang=ru, gml_path=about
     *
     * We need to translate that back into the real WordPress query vars
     * (pagename=about, or page_id=X, etc.) so WordPress serves the right content.
     * The output buffer will then translate the HTML.
     *
     * @param array $query_vars Parsed query vars
     * @return array Modified query vars
     */
    public function filter_request( $query_vars ) {
        if ( empty( $query_vars['gml_lang'] ) ) {
            return $query_vars;
        }

        $lang = class_exists( 'GML_Language_Utils' )
            ? GML_Language_Utils::normalize_code( $query_vars['gml_lang'] )
            : $query_vars['gml_lang'];
        if ( ! in_array( $lang, $this->languages, true ) ) {
            return $query_vars;
        }

        $path = $query_vars['gml_path'] ?? '';

        // Remove our custom vars — WordPress must not see them in the final query
        unset( $query_vars['gml_lang'], $query_vars['gml_path'] );

        // Empty path = language homepage
        if ( $path === '' || $path === '/' ) {
            if ( empty( $query_vars ) ) {
                // Pure homepage — no search or other params
                if ( get_option( 'show_on_front' ) === 'page' ) {
                    $front_id = (int) get_option( 'page_on_front' );
                    if ( $front_id ) {
                        return [ 'page_id' => $front_id ];
                    }
                }
                return [];
            }
            // Has extra params (e.g. ?s=keyword) — return them as-is
            return $query_vars;
        }

        $bare_path = trim( $path, '/' );

        // ── Strategy 1: url_to_postid() — most reliable for single posts/pages ──
        // This uses WordPress's own internal rewrite engine and handles all
        // post types (posts, pages, products, custom post types) correctly.
        // It's the same function WordPress uses internally.
        $post_id = url_to_postid( home_url( '/' . $bare_path . '/' ) );
        // An ignored, non-public CPT alias can make url_to_postid's own
        // query look like the static front page. Let the actual rewrite decide
        // unless this is the front page's real page path.
        if ( $post_id && $post_id === (int) get_option( 'page_on_front' ) ) {
            $page = get_page_by_path( $bare_path );
            if ( ! $page || (int) $page->ID !== $post_id ) $post_id = 0;
        }
        if ( $post_id ) {
            $post_type = get_post_type( $post_id );
            $object = get_post_type_object( $post_type );
            if ( ! $object || ! is_post_type_viewable( $object ) ) {
                return array_merge( $query_vars, [ 'error' => '404' ] );
            }
            $vars = $post_type === 'page'
                ? [ 'page_id' => $post_id ]
                : [ 'p' => $post_id, 'post_type' => $post_type ];
            return array_merge( $query_vars, $vars );
        }

        // ── Strategy 2: Rewrite rules — handles archives, feeds, pagination, etc ─
        // url_to_postid() only works for single posts/pages. For everything else
        // (shop page with pagination, category archives, feeds, author pages,
        // date archives, search, WooCommerce endpoints), we need to match
        // against WordPress's rewrite rules directly.
        global $wp, $wp_rewrite;
        $rewrite_rules = $wp_rewrite->wp_rewrite_rules();

        if ( ! empty( $rewrite_rules ) ) {
            foreach ( $rewrite_rules as $pattern => $rewrite ) {
                if ( ! preg_match( "#^{$pattern}#", $bare_path, $matches )
                  && ! preg_match( "#^{$pattern}#", urldecode( $bare_path ), $matches ) ) {
                    continue;
                }

                // Native parse_request expands CPT aliases before the request
                // filter runs. This second rewrite match must do the same;
                // returning product=slug alone otherwise becomes the blog query.
                $rewrite_str = preg_replace( '/^.*\?/', '', $rewrite );
                $resolved = [];
                parse_str( WP_MatchesMapRegex::apply( $rewrite_str, $matches ), $resolved );
                if ( isset( $resolved['gml_lang'] ) || isset( $resolved['gml_path'] ) ) continue;
                $resolved = array_intersect_key( $resolved, array_flip( $wp->public_query_vars ) );
                foreach ( get_post_types( [], 'objects' ) as $type => $object ) {
                    if ( $object->query_var && isset( $resolved[$object->query_var] )
                        && $resolved[$object->query_var] !== '' && is_post_type_viewable( $object ) ) {
                        $resolved['post_type'] = $type;
                        $resolved['name'] = $resolved[$object->query_var];
                    }
                }
                // Native parse_request also removes non-queryable post types.
                // Do not reintroduce them after that visibility check has run.
                if ( isset( $resolved['post_type'] ) ) {
                    $allowed = get_post_types( [ 'publicly_queryable' => true ] );
                    $types = array_values( array_intersect( (array) $resolved['post_type'], $allowed ) );
                    if ( ! $types ) return array_merge( $query_vars, [ 'error' => '404' ] );
                    $resolved['post_type'] = is_array( $resolved['post_type'] ) ? $types : $types[0];
                }
                $resolved = array_filter( $resolved, static function( $value ) { return $value !== ''; } );
                // A non-home path with no public query cannot become a blog.
                if ( ! $resolved ) return array_merge( $query_vars, [ 'error' => '404' ] );

                // ── Validate pagename rules (same as WP core parse_request) ──
                // WordPress's page rule (.?.+?) is very greedy and matches
                // almost any slug. WP core validates by checking if the page
                // actually exists. We must do the same, otherwise blog posts
                // and products get misrouted to pagename=X, WordPress can't
                // find a page with that slug, and falls back to the front page.
                if ( ! empty( $resolved['pagename'] ) ) {
                    $test_page = get_page_by_path( $resolved['pagename'] );
                    if ( ! $test_page ) {
                        continue; // not a real page — try next rule
                    }
                }

                // Skip our own GML rewrite rules (gml_lang/gml_path)
                if ( isset( $resolved['gml_lang'] ) || isset( $resolved['gml_path'] ) ) {
                    continue;
                }

                return array_merge( $query_vars, $resolved );
            }
        }

        // ── Strategy 3: last resort — try as pagename ────────────────────────
        return array_merge( $query_vars, [ 'pagename' => $bare_path ] );
    }



    /**
     * Prevent WordPress from redirecting /ru/about/ → /about/ (canonical redirect).
     * When the request URI has a language prefix, we're intentionally serving
     * content at a different URL — no redirect should happen.
     */
    public function prevent_canonical_redirect( $redirect_url, $requested_url = '' ) {
        $path = strtok( $_SERVER['REQUEST_URI'] ?? '/', '?' );
        $lang = class_exists( 'GML_URL_Helper' )
            ? GML_URL_Helper::detect_language( $path, $this->languages )
            : GML_Language_Utils::detect_prefix_from_path( $path, true );
        if ( $lang ) {
            return false;
        }
        return $redirect_url;
    }

    /**
     * Preserve language prefix in WordPress internal redirects.
     *
     * When WordPress issues a redirect (e.g. trailing slash normalization,
     * pagination redirect, WooCommerce cart/checkout redirect), the redirect
     * URL is generated without the language prefix. This filter checks if
     * the current request has a language prefix and, if the redirect target
     * is an internal URL without one, adds the prefix back.
     *
     * This prevents the "intermittent redirect to source language" issue
     * that occurs when WordPress internally redirects during navigation.
     */
    public function preserve_lang_in_redirect( $location, $status = 302 ) {
        if ( class_exists( 'GML_Publication_Gate' ) && GML_Publication_Gate::is_source_redirect() ) {
            return $location;
        }
        if ( empty( $this->languages ) ) {
            return $location;
        }

        // Detect current language from request URI
        $request_path = strtok( $_SERVER['REQUEST_URI'] ?? '/', '?' );
        $pat = class_exists( 'GML_Language_Utils' )
            ? GML_Language_Utils::language_pattern( $this->languages )
            : implode( '|', array_map( 'preg_quote', $this->languages ) );
        $current_lang = class_exists( 'GML_URL_Helper' )
            ? GML_URL_Helper::detect_language( $request_path, $this->languages )
            : null;
        if ( ! $current_lang && preg_match( '#^/(' . $pat . ')(/|$)#', $request_path, $m ) ) {
            $current_lang = $m[1];
        }
        if ( ! $current_lang ) {
            return $location; // not on a translated page
        }

        // Parse the redirect location
        $redirect_path = null;
        $is_absolute = preg_match( '#^https?://#i', $location ) || strpos( $location, '//' ) === 0;
        if ( $is_absolute ) {
            $redirect_path = class_exists( 'GML_URL_Helper' )
                ? GML_URL_Helper::internal_absolute_path( $location )
                : null;
            if ( $redirect_path === null ) {
                return $location;
            }
        } elseif ( isset( $location[0] ) && $location[0] === '/' ) {
            $redirect_path = $location;
        }

        if ( $redirect_path === null ) {
            return $location;
        }

        if ( class_exists( 'GML_URL_Helper' ) ) {
            $redirect_path = GML_URL_Helper::strip_home_path( $redirect_path );
        }

        // Skip admin/login/API/static resource paths
        if ( preg_match( '#^/(wp-admin|wp-login\.php|wp-json|wp-cron|wp-content|wp-includes)(/|$)#i', $redirect_path ) ) {
            return $location;
        }

        // Skip static file redirects
        if ( preg_match( '/\.(?:css|js|png|jpe?g|gif|svg|webp|ico|woff2?|ttf|eot|otf|mp4|webm|mp3|pdf|zip|xml|txt|map)(\?|$)/i', $redirect_path ) ) {
            return $location;
        }

        // Skip if redirect already has a language prefix
        if ( ( class_exists( 'GML_URL_Helper' ) && GML_URL_Helper::detect_language( $redirect_path, $this->languages ) )
            || preg_match( '#^/(' . $pat . ')(/|$)#', $redirect_path ) ) {
            return $location;
        }

        // Add language prefix
        $new_path = '/' . $current_lang . '/' . ltrim( $redirect_path, '/' );

        if ( $is_absolute ) {
            return home_url( $new_path );
        }
        return class_exists( 'GML_URL_Helper' ) ? GML_URL_Helper::to_root_relative_path( $new_path ) : $new_path;
    }

    // ── Language URL helpers ──────────────────────────────────────────────────

    /**
     * Build a map of language_code => absolute URL for the current page.
     */
    public static function get_language_urls() {
        if ( ! class_exists( 'GML_Resource_Identity' ) ) return [];
        $resource = GML_Resource_Identity::current_public();
        if ( ! $resource instanceof GML_Resource_Identity || ! $resource->is_eligible() ) return [];
        $urls = [];
        $source = GML_Language_Utils::normalize_code( get_option( 'gml_source_lang', 'en' ) );
        $languages = array_unique( array_merge( [ $source ], GML_Language_Utils::enabled_local_target_codes() ) );
        foreach ( $languages as $lang ) {
            $url = GML_URL_Helper::get_language_url( self::get_current_source_url( $resource ), $lang, $source, $languages );
            if ( $url !== '' ) $urls[$lang] = $url;
        }
        return $urls;
    }

    /** Request pagination is a URL context, not a new translation resource. */
    public static function is_paginated_archive() {
        return function_exists( 'is_paged' ) && is_paged()
            && ( is_archive() || is_home() ) && ! is_404();
    }

    public static function get_current_source_url( $resource ) {
        if ( ! $resource instanceof GML_Resource_Identity ) return '';
        $url = $resource->get_source_url();
        if ( ! self::is_paginated_archive() ) return $url;
        $page = (int) get_query_var( 'paged', 1 );
        if ( $page < 2 || $url === '' ) return $url;
        // Build only from the resource URL and WordPress's parsed page number.
        // Do not copy tracking/facet parameters or trust a raw request path.
        if ( ! get_option( 'permalink_structure' ) || strpos( $url, '?' ) !== false ) {
            return add_query_arg( 'paged', $page, $url );
        }
        global $wp_rewrite;
        $base = $wp_rewrite->pagination_base ?: 'page';
        return user_trailingslashit( trailingslashit( $url ) . $base . '/' . $page, 'paged' );
    }

    // ── Internal helpers ──────────────────────────────────────────────────────

    private function get_enabled_languages() {
        if ( class_exists( 'GML_Language_Utils' ) ) {
            return GML_Language_Utils::enabled_local_target_codes();
        }
        $codes = [];
        foreach ( get_option( 'gml_languages', [] ) as $lang ) {
            if ( ( $lang['enabled'] ?? true ) && ( $lang['site_mode'] ?? 'local' ) !== 'external' ) {
                $codes[] = $lang['code'];
            }
        }
        return $codes;
    }

    private static function get_all_language_codes() {
        if ( class_exists( 'GML_Language_Utils' ) ) {
            return GML_Language_Utils::local_configured_codes( true, false );
        }
        $source = get_option( 'gml_source_lang', 'en' );
        $codes  = [ $source ];
        foreach ( get_option( 'gml_languages', [] ) as $lang ) {
            if ( ( $lang['site_mode'] ?? 'local' ) !== 'external' ) $codes[] = $lang['code'];
        }
        return array_unique( $codes );
    }
}
