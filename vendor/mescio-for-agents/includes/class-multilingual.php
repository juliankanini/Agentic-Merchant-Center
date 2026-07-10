<?php
/**
 * Multilingual Helpers
 *
 * Language detection and translation link resolution.
 * Supports WPML, Polylang, TranslatePress, and plain WordPress locale.
 *
 * @package Mescio_For_Agents
 */

defined( 'ABSPATH' ) || exit;

class Mescio_For_Agents_I18n {

    /** ISO 639-1 languages supported in the admin UI. */
    const SUPPORTED_LANGUAGES = [
        'it' => [ '🇮🇹', 'Italiano',         'Italian' ],
        'en' => [ '🇬🇧', 'English',          'English' ],
        'es' => [ '🇪🇸', 'Español',          'Spanish' ],
        'fr' => [ '🇫🇷', 'Français',         'French' ],
        'de' => [ '🇩🇪', 'Deutsch',          'German' ],
        'pt' => [ '🇵🇹', 'Português',        'Portuguese' ],
        'nl' => [ '🇳🇱', 'Nederlands',       'Dutch' ],
        'pl' => [ '🇵🇱', 'Polski',           'Polish' ],
        'ru' => [ '🇷🇺', 'Русский',          'Russian' ],
        'ar' => [ '🇸🇦', 'العربية',          'Arabic' ],
        'zh' => [ '🇨🇳', '中文',             'Chinese' ],
        'ja' => [ '🇯🇵', '日本語',           'Japanese' ],
        'ko' => [ '🇰🇷', '한국어',           'Korean' ],
        'tr' => [ '🇹🇷', 'Türkçe',           'Turkish' ],
        'sv' => [ '🇸🇪', 'Svenska',          'Swedish' ],
        'da' => [ '🇩🇰', 'Dansk',            'Danish' ],
        'fi' => [ '🇫🇮', 'Suomi',            'Finnish' ],
        'nb' => [ '🇳🇴', 'Norsk',            'Norwegian' ],
        'cs' => [ '🇨🇿', 'Čeština',          'Czech' ],
        'ro' => [ '🇷🇴', 'Română',           'Romanian' ],
        'hu' => [ '🇭🇺', 'Magyar',           'Hungarian' ],
        'el' => [ '🇬🇷', 'Ελληνικά',        'Greek' ],
        'uk' => [ '🇺🇦', 'Українська',      'Ukrainian' ],
        'he' => [ '🇮🇱', 'עברית',           'Hebrew' ],
        'th' => [ '🇹🇭', 'ภาษาไทย',         'Thai' ],
        'vi' => [ '🇻🇳', 'Tiếng Việt',       'Vietnamese' ],
        'id' => [ '🇮🇩', 'Bahasa Indonesia', 'Indonesian' ],
    ];

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Detect the language of a post.
     *
     * Priority:
     *   0. Manual override from plugin settings
     *   1. WPML
     *   2. Polylang
     *   3. TranslatePress (post meta)
     *   4. WordPress site locale
     */
    public static function detect_post_language( WP_Post $post ): string {
        // 0. Manual override from settings
        $override = get_option( 'mescio_primary_lang', '' );
        if ( $override ) {
            return $override;
        }
        // 1. WPML
        if ( function_exists( 'wpml_get_language_information' ) ) {
            $info = apply_filters( 'wpml_post_language_details', null, $post->ID ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML third-party hook
            if ( is_array( $info ) && ! empty( $info['language_code'] ) ) {
                return strtolower( trim( $info['language_code'] ) );
            }
        }
        // 2. Polylang
        if ( function_exists( 'pll_get_post_language' ) ) {
            $lang = pll_get_post_language( $post->ID, 'slug' );
            if ( $lang ) {
                return strtolower( $lang );
            }
        }
        // 3. TranslatePress
        $trp_lang = get_post_meta( $post->ID, 'trp_language', true );
        if ( $trp_lang ) {
            return strtolower( substr( $trp_lang, 0, 5 ) );
        }
        // 4. WordPress locale
        $locale = get_locale();
        if ( $locale ) {
            $parts = explode( '_', $locale );
            if ( count( $parts ) === 2 && strtoupper( $parts[0] ) !== $parts[1] ) {
                return strtolower( $parts[0] ) . '-' . strtoupper( $parts[1] );
            }
            return strtolower( $parts[0] );
        }
        return 'und';
    }

    /**
     * Return an associative array of [ lang_code => permalink ] for all
     * available translations of a post.
     *
     * Falls back to the manually configured extra-language list.
     */
    public static function get_available_translations( WP_Post $post ): array {
        $result = [];
        // WPML
        if ( function_exists( 'icl_get_languages' ) ) {
            $languages = icl_get_languages( 'skip_missing=1' );
            foreach ( $languages as $lang_code => $lang_data ) {
                $translated_id = apply_filters( 'wpml_object_id', $post->ID, $post->post_type, false, $lang_code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML third-party hook
                if ( $translated_id && $translated_id !== $post->ID ) {
                    $url = get_permalink( $translated_id );
                    if ( $url ) {
                        $result[ $lang_code ] = $url;
                    }
                }
            }
            return $result;
        }
        // Polylang
        if ( function_exists( 'pll_get_post_translations' ) ) {
            $translations = pll_get_post_translations( $post->ID );
            foreach ( $translations as $lang_code => $post_id ) {
                if ( $post_id !== $post->ID ) {
                    $url = get_permalink( $post_id );
                    if ( $url ) {
                        $result[ $lang_code ] = $url;
                    }
                }
            }
            return $result;
        }
        // Fallback: manually configured extra languages
        $extra_langs = (array) get_option( 'mescio_extra_langs', [] );
        $permalink   = get_permalink( $post->ID );
        foreach ( $extra_langs as $lang_code ) {
            $result[ $lang_code ] = $permalink;
        }
        return $result;
    }

    /**
     * Detect the site's primary language code from the WordPress locale.
     * Falls back to 'en' if the code is not in SUPPORTED_LANGUAGES.
     */
    public static function detect_site_language(): string {
        $code = strtolower( explode( '_', get_locale() )[0] );
        return array_key_exists( $code, self::SUPPORTED_LANGUAGES ) ? $code : 'en';
    }
}
