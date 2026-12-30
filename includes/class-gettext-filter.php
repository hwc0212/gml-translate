<?php
/**
 * Reuse stored translations for WordPress gettext output. Missing strings are
 * discovered only when the existing HTML parser actually sees them in output;
 * registry lookups and backend template descriptions never create queue work.
 * @package GML_Translate
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class GML_Gettext_Filter {

    /** @var string Target language code (e.g. 'ru', 'es') */
    private $target_lang = '';

    /** @var string Source language code */
    private $source_lang = '';

    /**
     * In-memory lookup: md5(text) => translated_text.
     * Populated from the GML translation dictionary on first use.
     * @var array<string, string>|null
     */
    private $dict = null;

    /**
     * Strings we've already seen and know are not in the dictionary.
     * Avoids re-computing the lookup hash for the same string
     * when __() is called multiple times with the same text.
     * @var array<string, true>
     */
    private $miss_cache = [];

    private $kept = [];

    public function __construct() {
        // Detect language early — before template_redirect (priority 1).
        // We hook into 'wp' which fires after query parsing but before template loading.
        add_action( 'wp', [ $this, 'maybe_activate' ], 1 );
    }

    /**
     * Activate gettext filtering if we're on a translated page.
     */
    public function maybe_activate() {
        // Skip admin, AJAX, REST, cron
        if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
            return;
        }
        if ( defined( 'DOING_CRON' ) && DOING_CRON ) {
            return;
        }

        // Skip for logged-in users — the admin bar is rendered with gettext
        // strings from WordPress core and plugins (Elementor, WooCommerce, etc.).
        // These plugins may call __() during init/wp_loaded and cache the result,
        // so we cannot reliably suspend gettext only during admin bar rendering.
        // Logged-in users still get page content translated via the output buffer's
        // str_replace pipeline (which uses extract_no_translate_blocks to protect
        // the admin bar from str_replace damage).
        if ( is_user_logged_in() ) {
            return;
        }

        $this->source_lang = get_option( 'gml_source_lang', 'en' );
        $this->target_lang = $this->detect_language();

        if ( ! $this->target_lang || $this->target_lang === $this->source_lang ) {
            return;
        }

        if ( ! GML_Translation_State::multilingual_enabled() ) {
            return;
        }

        $this->kept=GML_Item_Resolution::kept_hashes(GML_Resource_Identity::current_public(),$this->target_lang);
        // Hook into WordPress gettext filters.
        // Priority 10 is fine — we want to run after any plugin that modifies
        // the source string but before the string reaches the template.
        add_filter( 'gettext',              [ $this, 'filter_gettext' ],              10, 3 );
        add_filter( 'gettext_with_context', [ $this, 'filter_gettext_with_context' ], 10, 4 );
        add_filter( 'ngettext',             [ $this, 'filter_ngettext' ],             10, 5 );
        add_filter( 'ngettext_with_context',[ $this, 'filter_ngettext_with_context' ],10, 6 );

    }

    // ── Gettext filter callbacks ─────────────────────────────────────────────

    /**
     * Filter for __() and _e().
     *
     * @param string $translation Translated text (from .mo file or original).
     * @param string $text        Original text.
     * @param string $domain      Text domain.
     * @return string GML-translated text or original.
     */
    public function filter_gettext( $translation, $text, $domain ) {
        return $this->translate_string( $translation );
    }

    /**
     * Filter for _x() and _ex().
     */
    public function filter_gettext_with_context( $translation, $text, $context, $domain ) {
        return $this->translate_string( $translation );
    }

    /**
     * Filter for _n().
     */
    public function filter_ngettext( $translation, $single, $plural, $number, $domain ) {
        return $this->translate_string( $translation );
    }

    /**
     * Filter for _nx().
     */
    public function filter_ngettext_with_context( $translation, $single, $plural, $number, $context, $domain ) {
        return $this->translate_string( $translation );
    }

    // ── Core translation logic ───────────────────────────────────────────────

    /**
     * Translate a single string using the GML dictionary.
     *
     * @param string $text The string to translate (already passed through WP's
     *                     own .mo translation, so it's in the WP locale language).
     * @return string Translated string or original.
     */
    private function translate_string( $text ) {
        // Skip empty, numeric, very short strings
        $trimmed = trim( $text );
        if ( $trimmed === '' || is_numeric( $trimmed ) || mb_strlen( $trimmed ) < 2 ) {
            return $text;
        }

        // sprintf runs after gettext. The final composed text is the source
        // owned by the HTML manifest/TM; translating this template changes its
        // hash and makes source readiness disagree with runtime output.
        if ( preg_match( '/%(?:\d+\$)?[-+0-9.*]*[bcdeEfFgGosuxX]/', $trimmed ) ) {
            return $text;
        }

        // Lazy-load dictionary on first call
        if ( $this->dict === null ) {
            $this->load_dictionary();
        }

        // Fast path: already known to be a miss — skip md5 + dict lookup + is_translatable
        // WordPress calls __() / _e() hundreds of times per page, and many strings
        // repeat (e.g. "Search", "Menu", "Close"). The miss cache avoids redundant
        // work for strings we've already checked and know aren't in the dictionary.
        if ( isset( $this->miss_cache[ $trimmed ] ) ) {
            return $text;
        }

        $hash = md5( $trimmed );
        if(isset($this->kept[$hash]) && $this->kept[$hash]['context_type']==='text'
            && hash_equals($this->kept[$hash]['source_digest'],hash('sha256',$trimmed))) return $text;

        // Check dictionary
        if ( isset( $this->dict[ $hash ] ) ) {
            $translated = $this->dict[ $hash ];
            if ( class_exists( 'GML_Translation_Output_Buffer', false ) ) {
                GML_Translation_Output_Buffer::register_pretranslated_text( $translated, $this->target_lang );
            }
            return $translated;
        }

        // Not in dictionary — record as miss so we skip it on repeat calls.
        $this->miss_cache[ $trimmed ] = true;

        // A gettext lookup is not evidence of rendered content. The existing
        // HTML parser/Translator owns missing visible strings and attributes.
        return $text;
    }

    /**
     * Load the translation dictionary from GML_Translator's preloaded cache.
     */
    private function load_dictionary() {
        $translator = new GML_Translator();
        $this->dict = $translator->get_dictionary( $this->target_lang );
        if ( $translator->full_dictionary_read_failed() ) {
            GML_Translation_Output_Buffer::register_gettext_failure( $this->target_lang );
        }
    }

    /** Compatibility for callers of the old request-local shutdown callback. */
    public function flush_pending() {
        // No queue writes: unrendered WordPress registration metadata is not
        // a page translation asset. Visible misses use the normal HTML path.
    }

    // ── Language detection ────────────────────────────────────────────────────

    /**
     * Detect target language from URL prefix.
     * Same logic as GML_Output_Buffer::get_url_language().
     */
    private function detect_language() {
        $uri  = $_SERVER['REQUEST_URI'] ?? '';
        $path = strtok( $uri, '?' );
        if ( preg_match( '#^/([a-z]{2})(/|$)#', $path, $m ) ) {
            $lang = $m[1];
            $configured = get_option( 'gml_languages', [] );
            foreach ( $configured as $l ) {
                if ( ( $l['enabled'] ?? true ) && $l['code'] === $lang ) {
                    return $lang;
                }
            }
        }
        return null;
    }
}
