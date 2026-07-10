<?php
/**
 * Markdown Generator
 *
 * Converts WP_Post objects and raw HTML to clean Markdown with YAML front matter.
 * Handles WooCommerce product data, page-builder cleanup, and token estimation.
 *
 * @package Mescio_For_Agents
 */

defined( 'ABSPATH' ) || exit;

class Mescio_For_Agents_Markdown {

    // ── Meta keys ────────────────────────────────────────────────────────────
    const META_DESCRIPTION = '_mescio_ai_description';
    const META_CONTENT     = '_mescio_ai_content';

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Convert a WP_Post to a full Markdown string with YAML front matter.
     */
    public static function post_to_markdown( WP_Post $post ): string {
        $lines = [];

        $description   = self::get_excerpt( $post );
        $permalink     = get_permalink( $post->ID );
        $lang          = Mescio_For_Agents_I18n::detect_post_language( $post );
        $modified      = get_post_modified_time( 'c', true, $post );
        $translations  = Mescio_For_Agents_I18n::get_available_translations( $post );

        // ── YAML front matter ────────────────────────────────────────────────
        $lines[] = '---';
        $lines[] = 'title: "' . self::yaml_escape( get_the_title( $post ) ) . '"';
        $lines[] = 'url: "' . esc_url_raw( $permalink ) . '"';
        $lines[] = 'lang: "' . esc_html( $lang ) . '"';
        $lines[] = 'type: "' . esc_html( $post->post_type ) . '"';
        if ( $description ) {
            $lines[] = 'description: "' . self::yaml_escape( $description ) . '"';
        }
        $lines[] = 'last_modified: "' . esc_html( $modified ) . '"';

        // Categories / tags
        $cats  = self::get_terms_list( $post, 'category' );
        $tags  = self::get_terms_list( $post, 'post_tag' );
        if ( $cats ) $lines[] = 'categories: [' . esc_html( $cats ) . ']';
        if ( $tags ) $lines[] = 'tags: [' . esc_html( $tags ) . ']';

        // Translation links (WPML / Polylang / TranslatePress)
        if ( ! empty( $translations ) ) {
            $lines[] = 'translations:';
            foreach ( $translations as $lc => $url ) {
                $lines[] = '  ' . esc_html( $lc ) . ': "' . esc_url_raw( $url ) . '"';
            }
        }

        // WooCommerce product data
        if ( $post->post_type === 'product' && function_exists( 'wc_get_product' ) ) {
            $product = wc_get_product( $post->ID );
            if ( $product instanceof WC_Product ) {
                $lines[] = 'price: "' . esc_html( $product->get_price_html() ) . '"';
                $lines[] = 'sku: "' . esc_html( $product->get_sku() ) . '"';
                $lines[] = 'in_stock: ' . ( $product->is_in_stock() ? 'true' : 'false' );
                $avg = $product->get_average_rating();
                if ( $avg ) {
                    $lines[] = 'rating: ' . esc_html( $avg );
                }
                $attrs = $product->get_attributes();
                if ( ! empty( $attrs ) ) {
                    $lines[] = 'attributes:';
                    foreach ( $attrs as $attr ) {
                        $name  = wc_attribute_label( $attr->get_name() );
                        $terms = $attr->is_taxonomy()
                            ? implode( ', ', wp_list_pluck( $attr->get_terms(), 'name' ) )
                            : $attr->get_options()[0] ?? '';
                        if ( $terms ) {
                            $lines[] = '  ' . esc_html( $name ) . ': "' . esc_html( $terms ) . '"';
                        }
                    }
                }
            }
        }

        // Custom fields (ACF or plain post meta)
        $custom = self::get_custom_meta( $post );
        if ( ! empty( $custom ) ) {
            $lines[] = 'custom_fields:';
            foreach ( $custom as $key => $value ) {
                $lines[] = '  ' . esc_html( $key ) . ': ' . self::yaml_value( $value );
            }
        }

        $lines[] = '---';
        $lines[] = '';

        // ── Body ─────────────────────────────────────────────────────────────
        $lines[] = '# ' . get_the_title( $post );
        $lines[] = '';

        $body = self::get_ai_body( $post );
        $lines[] = $body;

        return implode( "\n", $lines );
    }

    /**
     * Convert raw HTML to Markdown.
     * Handles headings, bold, italic, links, images, code, blockquote, lists, tables.
     * Strips page-builder shortcodes and noise.
     */
    public static function html_to_markdown( string $html ): string {
        // ── Strip page-builder shortcodes BEFORE do_shortcode ────────────────
        // These builders output massive CSS/attribute blobs that are useless
        // for AI agents. We strip both the opening/closing tags AND any content
        // that is purely structural (wrapper rows, columns, sections).
        //
        // Strategy:
        //   1. Remove self-closing and opening tags for known structural prefixes.
        //   2. Remove the matching closing tags.
        //   3. Run do_shortcode() only for whatever non-builder shortcodes remain
        //      (e.g. [gallery], [caption], custom plugin shortcodes).

        // WPBakery (Visual Composer) — prefixes: vc_
        // Strip self-closing first, then wrap pairs [vc_*]…[/vc_*] recursively.
        // We loop up to 10 times to handle deeply nested structures.
        for ( $i = 0; $i < 10; $i++ ) {
            $before = $html;
            // Self-closing: [vc_single_image ... /] or just [vc_tag ...]
            $html = preg_replace( '/\[vc_[^\]]*\/\]/s', '', $html );
            // Opening + content + closing pairs
            $html = preg_replace( '/\[vc_[^\]]*\].*?\[\/vc_[^\]]*\]/s', '', $html );
            // Orphaned opening tags (no matching close)
            $html = preg_replace( '/\[vc_[^\]]*\]/', '', $html );
            // Orphaned closing tags
            $html = preg_replace( '/\[\/vc_[^\]]*\]/', '', $html );
            if ( $html === $before ) break;
        }

        // Divi — prefixes: et_pb_
        for ( $i = 0; $i < 10; $i++ ) {
            $before = $html;
            $html = preg_replace( '/\[et_pb_[^\]]*\/\]/s', '', $html );
            $html = preg_replace( '/\[et_pb_[^\]]*\].*?\[\/et_pb_[^\]]*\]/s', '', $html );
            $html = preg_replace( '/\[et_pb_[^\]]*\]/', '', $html );
            $html = preg_replace( '/\[\/et_pb_[^\]]*\]/', '', $html );
            if ( $html === $before ) break;
        }

        // Beaver Builder — prefixes: fl_
        for ( $i = 0; $i < 10; $i++ ) {
            $before = $html;
            $html = preg_replace( '/\[fl_[^\]]*\/\]/s', '', $html );
            $html = preg_replace( '/\[fl_[^\]]*\].*?\[\/fl_[^\]]*\]/s', '', $html );
            $html = preg_replace( '/\[fl_[^\]]*\]/', '', $html );
            $html = preg_replace( '/\[\/fl_[^\]]*\]/', '', $html );
            if ( $html === $before ) break;
        }

        // Fusion Builder (Avada) — prefixes: fusion_
        for ( $i = 0; $i < 10; $i++ ) {
            $before = $html;
            $html = preg_replace( '/\[fusion_[^\]]*\/\]/s', '', $html );
            $html = preg_replace( '/\[fusion_[^\]]*\].*?\[\/fusion_[^\]]*\]/s', '', $html );
            $html = preg_replace( '/\[fusion_[^\]]*\]/', '', $html );
            $html = preg_replace( '/\[\/fusion_[^\]]*\]/', '', $html );
            if ( $html === $before ) break;
        }

        // SiteOrigin Page Builder — prefixes: sow_, so_
        $html = preg_replace( '/\[\/?so[w]?_[^\]]*\]/s', '', $html );

        // Cornerstone / X Theme — prefixes: cs_, x_
        for ( $i = 0; $i < 10; $i++ ) {
            $before = $html;
            $html = preg_replace( '/\[cs_[^\]]*\].*?\[\/cs_[^\]]*\]/s', '', $html );
            $html = preg_replace( '/\[\/?cs_[^\]]*\]/', '', $html );
            $html = preg_replace( '/\[x_[^\]]*\].*?\[\/x_[^\]]*\]/s', '', $html );
            $html = preg_replace( '/\[\/?x_[^\]]*\]/', '', $html );
            if ( $html === $before ) break;
        }

        // WoodMart theme shortcodes — prefixes: woodmart_
        for ( $i = 0; $i < 10; $i++ ) {
            $before = $html;
            $html = preg_replace( '/\[woodmart_[^\]]*\].*?\[\/woodmart_[^\]]*\]/s', '', $html );
            $html = preg_replace( '/\[\/?woodmart_[^\]]*\]/', '', $html );
            if ( $html === $before ) break;
        }

        // Generic safety net: any remaining shortcode with base64-looking attributes
        // (very long strings of alphanumeric chars, typical of builder blobs like
        // responsive_spacing="eyJ...") → strip the entire shortcode tag.
        $html = preg_replace( '/\[[^\]]{200,}\]/', '', $html );

        // Now run do_shortcode() for legitimate shortcodes (gallery, caption, etc.)
        $html = do_shortcode( $html );

        // Strip <style> and <script> blocks injected by page builders after do_shortcode.
        $html = preg_replace( '/<style[^>]*>.*?<\/style>/is', '', $html );
        $html = preg_replace( '/<script[^>]*>.*?<\/script>/is', '', $html );

        // Strip Elementor structural wrapper <div> tags (keep inner content).
        // Elementor nests many layers of <div class="elementor-*"> which
        // produce cascades of blank lines after conversion.
        $html = preg_replace( '/<div[^>]+class="[^"]*elementor[^"]*"[^>]*>/i', '', $html );
        $html = preg_replace( '/<div[^>]+data-elementor[^>]*>/i', '', $html );

        // Tables first (before other transforms strip structure)
        $html = preg_replace_callback(
            '/<table[^>]*>(.*?)<\/table>/is',
            [ __CLASS__, 'convert_table' ],
            $html
        );

        // Block elements → Markdown
        $html = preg_replace_callback(
            '/<pre[^>]*><code(?:\s+class="language-([^"]*)")?>(.*?)<\/code><\/pre>/is',
            static function ( array $m ): string {
                return "\n\n```" . $m[1] . "\n" . html_entity_decode( wp_strip_all_tags( $m[2] ) ) . "\n```\n\n";
            },
            $html
        );
        $html = preg_replace_callback(
            '/<code>(.*?)<\/code>/is',
            static function ( array $m ): string {
                $inner = trim( html_entity_decode( wp_strip_all_tags( $m[1] ) ) );
                return '`' . $inner . '`';
            },
            $html
        );
        $html = preg_replace( '/<h1[^>]*>(.*?)<\/h1>/is', "\n\n# $1\n\n", $html );
        $html = preg_replace( '/<h2[^>]*>(.*?)<\/h2>/is', "\n\n## $1\n\n", $html );
        $html = preg_replace( '/<h3[^>]*>(.*?)<\/h3>/is', "\n\n### $1\n\n", $html );
        $html = preg_replace( '/<h4[^>]*>(.*?)<\/h4>/is', "\n\n#### $1\n\n", $html );
        $html = preg_replace( '/<h5[^>]*>(.*?)<\/h5>/is', "\n\n##### $1\n\n", $html );
        $html = preg_replace( '/<h6[^>]*>(.*?)<\/h6>/is', "\n\n###### $1\n\n", $html );
        $html = preg_replace( '/<blockquote[^>]*>(.*?)<\/blockquote>/is', "\n\n> $1\n\n", $html );
        $html = preg_replace( '/<strong[^>]*>(.*?)<\/strong>/is', '**$1**', $html );
        $html = preg_replace( '/<b[^>]*>(.*?)<\/b>/is', '**$1**', $html );
        $html = preg_replace( '/<em[^>]*>(.*?)<\/em>/is', '_$1_', $html );
        $html = preg_replace( '/<i[^>]*>(.*?)<\/i>/is', '_$1_', $html );
        $html = preg_replace( '/<a[^>]*href="([^"]*)"[^>]*>(.*?)<\/a>/is', '[$2]($1)', $html );
        $html = preg_replace( '/<img[^>]*alt="([^"]*)"[^>]*src="([^"]*)"[^>]*\/?>/is', '![$1]($2)', $html );
        $html = preg_replace( '/<img[^>]*src="([^"]*)"[^>]*alt="([^"]*)"[^>]*\/?>/is', '![$2]($1)', $html );
        $html = preg_replace( '/<br\s*\/?>/i', "\n", $html );
        $html = preg_replace( '/<hr\s*\/?>/i', "\n---\n", $html );

        // Lists
        $html = preg_replace( '/<li[^>]*>(.*?)<\/li>/is', "- $1\n", $html );
        $html = preg_replace( '/<\/?[ou]l[^>]*>/i', "\n", $html );

        // Paragraphs
        $html = preg_replace( '/<p[^>]*>(.*?)<\/p>/is', "$1\n\n", $html );
        // Non-structural divs: replace with a space, not a newline.
        // Elementor and other builders wrap inline text in divs;
        // using \n here is the main cause of excess blank lines.
        $html = preg_replace( '/<div[^>]*>(.*?)<\/div>/is', "$1 ", $html );

        // Strip remaining tags
        $html = wp_strip_all_tags( $html );

        // Decode entities
        $html = html_entity_decode( $html, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

        // Normalise whitespace
        // Collapse 2+ blank lines to exactly one blank line between blocks.
        // One blank line (\n\n) is the correct Markdown paragraph separator;
        // more than that adds visual noise without semantic value.
        $html = preg_replace( '/[ \t]+$/m', '', $html );          // trailing spaces per line
        $html = preg_replace( '/^[ \t]+/m', '', $html );           // leading spaces per line
        $html = preg_replace( '/\n{3,}/', "\n\n", $html );       // max one blank line
        $html = preg_replace( '/\n{2,}(#+\s)/m', "\n\n$1", $html ); // headings stay separated

        return trim( $html );
    }

    /**
     * Rough token estimate (1 token ≈ 4 chars).
     */
    public static function estimate_tokens( string $text ): int {
        return (int) ceil( mb_strlen( $text ) / 4 );
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * Convert an HTML table to a Markdown table.
     */
    private static function convert_table( array $m ): string {
        $html  = $m[1];
        $rows  = [];
        preg_match_all( '/<tr[^>]*>(.*?)<\/tr>/is', $html, $tr_matches );
        foreach ( $tr_matches[1] as $row_html ) {
            $cells = [];
            preg_match_all( '/<t[dh][^>]*>(.*?)<\/t[dh]>/is', $row_html, $cell_matches );
            foreach ( $cell_matches[1] as $cell ) {
                $cells[] = trim( wp_strip_all_tags( html_entity_decode( $cell ) ) );
            }
            $rows[] = $cells;
        }
        if ( empty( $rows ) ) return $m[0];

        $out  = "\n\n";
        $out .= '| ' . implode( ' | ', $rows[0] ) . " |\n";
        $out .= '| ' . implode( ' | ', array_fill( 0, count( $rows[0] ), '---' ) ) . " |\n";
        foreach ( array_slice( $rows, 1 ) as $row ) {
            // Pad or trim row to header width
            while ( count( $row ) < count( $rows[0] ) ) $row[] = '';
            $row  = array_slice( $row, 0, count( $rows[0] ) );
            $out .= '| ' . implode( ' | ', $row ) . " |\n";
        }
        return $out . "\n";
    }

    /**
     * Return the AI description or fall back to WP excerpt.
     *
     * On multilingual sites (WPML, Polylang) the $post object may be the
     * default-language post even when the index is being built for a translated
     * URL. We resolve the correct translated post ID so the excerpt is always
     * in the right language.
     *
     * Shortcodes (WPBakery, WoodMart, etc.) are stripped before returning so
     * that builder markup never leaks into the llms.txt index.
     */
    public static function get_excerpt( WP_Post $post ): string {
        // Resolve the translated post if a language plugin is active.
        $post = self::maybe_get_translated_post( $post );

        $ai = get_post_meta( $post->ID, self::META_DESCRIPTION, true );
        if ( $ai ) return self::strip_shortcode_noise( wp_strip_all_tags( $ai ) );

        if ( $post->post_excerpt ) {
            return self::strip_shortcode_noise( wp_strip_all_tags( $post->post_excerpt ) );
        }

        // Auto-trim from content — strip shortcode tags first, then HTML.
        $plain = self::strip_shortcode_noise( $post->post_content );
        $plain = wp_strip_all_tags( $plain );
        $plain = preg_replace( '/\s+/', ' ', $plain );
        $words = explode( ' ', trim( $plain ) );
        return implode( ' ', array_slice( $words, 0, 40 ) );
    }

    /**
     * Strip page-builder shortcode tags (and their content) from a raw string.
     * Used by get_excerpt() so that llms.txt index lines are clean.
     *
     * This mirrors the logic in html_to_markdown() but operates on raw
     * post_content / post_excerpt before do_shortcode() is ever called.
     */
    private static function strip_shortcode_noise( string $text ): string {
        $builders = [ 'vc_', 'et_pb_', 'fl_', 'fusion_', 'cs_', 'x_', 'woodmart_' ];
        foreach ( $builders as $prefix ) {
            for ( $i = 0; $i < 10; $i++ ) {
                $before = $text;
                // Self-closing
                $text = preg_replace( '/\[' . $prefix . '[^\]]*\/\]/s', '', $text );
                // Open+content+close pairs
                $text = preg_replace( '/\[' . $prefix . '[^\]]*\].*?\[\/' . $prefix . '[^\]]*\]/s', '', $text );
                // Orphaned open/close tags
                $text = preg_replace( '/\[\/?(' . $prefix . ')[^\]]*\]/', '', $text );
                if ( $text === $before ) break;
            }
        }
        // SiteOrigin
        $text = preg_replace( '/\[\/?so[w]?_[^\]]*\]/s', '', $text );
        // Generic: any shortcode tag longer than 200 chars (base64 blobs)
        $text = preg_replace( '/\[[^\]]{200,}\]/', '', $text );
        // Any remaining shortcode bracket pairs
        $text = preg_replace( '/\[[^\]]+\]/', '', $text );

        return trim( $text );
    }

    /**
     * If WPML or Polylang is active, return the translated version of $post
     * matching the current language context. Falls back to $post unchanged.
     *
     * Reads the mescio_llms_lang query var (set by early_intercept from the
     * request URL) as the primary language source, so excerpts are correct
     * even before WPML/Polylang have set their own language context.
     */
    private static function maybe_get_translated_post( WP_Post $post ): WP_Post {
        // Primary: language detected from request URL (/en/llms.txt → "en").
        $url_lang = sanitize_key( (string) get_query_var( 'mescio_llms_lang', '' ) );
        $lang     = $url_lang;

        // Fallback: ask WPML / Polylang for the current language.
        if ( ! $lang && function_exists( 'icl_object_id' ) ) {
            $lang = (string) apply_filters( 'wpml_current_language', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        }
        if ( ! $lang && function_exists( 'pll_current_language' ) ) {
            $lang = (string) pll_current_language( 'slug' );
        }

        if ( ! $lang ) return $post;

        // WPML
        if ( function_exists( 'icl_object_id' ) ) {
            $tid = icl_object_id( $post->ID, $post->post_type, false, $lang );
            if ( $tid && $tid !== $post->ID ) {
                $p = get_post( $tid );
                if ( $p instanceof WP_Post ) return $p;
            }
        }
        // Polylang
        if ( function_exists( 'pll_get_post' ) ) {
            $tid = pll_get_post( $post->ID, $lang );
            if ( $tid && $tid !== $post->ID ) {
                $p = get_post( $tid );
                if ( $p instanceof WP_Post ) return $p;
            }
        }

        return $post;
    }

    /**
     * Return the Markdown body: custom AI content override or converted HTML.
     */
    private static function get_ai_body( WP_Post $post ): string {
        $override = get_post_meta( $post->ID, self::META_CONTENT, true );
        if ( $override ) return $override;
        $content = apply_filters( 'the_content', $post->post_content );
        return self::html_to_markdown( $content );
    }

    /**
     * Return a comma-separated list of term names for a given taxonomy.
     */
    private static function get_terms_list( WP_Post $post, string $taxonomy ): string {
        $terms = get_the_terms( $post->ID, $taxonomy );
        if ( ! $terms || is_wp_error( $terms ) ) return '';
        return implode( ', ', wp_list_pluck( $terms, 'name' ) );
    }

    /**
     * Escape a string for inclusion in a YAML double-quoted scalar.
     */
    private static function yaml_escape( string $value ): string {
        return str_replace( [ '\\', '"', "\n", "\r" ], [ '\\\\', '\\"', '\n', '' ], $value );
    }

    // ── Custom meta ───────────────────────────────────────────────────────────

    /**
     * Meta key prefixes / exact keys produced by common plugins that carry no
     * semantic value for an AI agent and should be silently skipped.
     *
     * The list is intentionally conservative: we only block keys we *know* are
     * structural/internal. Unknown user-defined keys are always exposed.
     */
    const BLOCKED_META_PREFIXES = [
        // WordPress internals
        '_edit_', '_wp_', '_encloseme', '_pingme', '_thumbnail_id',
        // Our own plugin
        '_mescio_',
        // Elementor
        '_elementor_', 'elementor_',
        // Yoast SEO
        '_yoast_wpseo_', '_yst_',
        // RankMath
        'rank_math_',
        // All in One SEO
        '_aioseop_',
        // WooCommerce internals (product data is already in its own block)
        '_wc_', '_product_', 'total_sales', '_price', '_regular_price',
        '_sale_price', '_sku', '_stock', '_weight', '_length', '_width',
        '_height', '_upsell_ids', '_crosssell_ids', '_purchase_note',
        '_wc_average_rating', '_wc_rating_count', '_wc_review_count',
        '_downloadable', '_virtual', '_manage_stock', '_backorders',
        '_sold_individually', '_tax_status', '_tax_class',
        // WPML
        'wpml_', '_icl_',
        // Polylang
        '_pll_',
        // Jetpack
        '_jetpack_', 'jetpack_',
        // Post thumbnail (already surfaceable via featured image in body)
        '_thumbnail_id',
        // Revolution Slider / WPBakery
        '_rs_', 'vc_',
    ];

    /**
     * Return public custom fields for a post, preferring ACF field labels.
     *
     * Priority:
     *   1. If ACF is active: use get_fields() — returns label-keyed, typed values.
     *   2. Otherwise: read raw post meta, skip internal/plugin keys and
     *      serialized values, return whatever is left.
     *
     * Developers can add or remove entries via the filter:
     *   add_filter( 'mescio_custom_meta', function( $fields, $post ) { ... }, 10, 2 );
     *
     * @return array<string, scalar>  key => scalar value (strings, ints, floats, bools)
     */
    private static function get_custom_meta( WP_Post $post ): array {
        // ── ACF path ──────────────────────────────────────────────────────────
        if ( function_exists( 'get_fields' ) ) {
            $acf = get_fields( $post->ID );
            if ( is_array( $acf ) && ! empty( $acf ) ) {
                $flat = self::flatten_acf( $acf );
                // Apply sensitive key filter even on ACF label-keyed fields
                $flat = array_filter(
                    $flat,
                    static fn( $key ) => ! self::key_looks_sensitive( $key ),
                    ARRAY_FILTER_USE_KEY
                );
                /** @var array<string,scalar> $flat */
                return apply_filters( 'mescio_custom_meta', $flat, $post );
            }
        }

        // ── Plain post meta path ──────────────────────────────────────────────
        $all = get_post_meta( $post->ID );
        if ( ! is_array( $all ) ) {
            return [];
        }

        $result = [];
        foreach ( $all as $key => $values ) {
            // Skip private / internal keys (start with _)
            if ( str_starts_with( $key, '_' ) ) {
                continue;
            }
            // Skip keys matching known plugin prefixes
            $blocked = false;
            foreach ( self::BLOCKED_META_PREFIXES as $prefix ) {
                if ( str_starts_with( $key, $prefix ) ) {
                    $blocked = true;
                    break;
                }
            }
            if ( $blocked ) {
                continue;
            }

            // Skip keys whose name suggests sensitive data
            if ( self::key_looks_sensitive( $key ) ) continue;

            $raw = $values[0] ?? '';

            // Skip serialized / JSON blobs — not human-readable
            if ( is_serialized( $raw ) ) continue;
            $decoded = json_decode( $raw, true );
            if ( json_last_error() === JSON_ERROR_NONE && is_array( $decoded ) ) continue;

            // Skip empty strings
            $scalar = wp_strip_all_tags( (string) $raw );
            if ( $scalar === '' ) continue;

            $result[ $key ] = $scalar;
        }

        /** @var array<string,scalar> $result */
        return apply_filters( 'mescio_custom_meta', $result, $post );
    }

    /**
     * Recursively flatten an ACF field array into dot-notation keys with scalar leaves.
     * Arrays of scalars are joined with ", ". Nested groups use "parent.child" keys.
     *
     * @param  array<string,mixed>  $fields
     * @param  string               $prefix
     * @return array<string,scalar>
     */
    private static function flatten_acf( array $fields, string $prefix = '' ): array {
        $out = [];
        foreach ( $fields as $key => $value ) {
            $full_key = $prefix ? $prefix . '.' . $key : $key;

            if ( is_array( $value ) ) {
                // Nested group or repeater
                $nested = self::flatten_acf( $value, $full_key );
                if ( ! empty( $nested ) ) {
                    $out = array_merge( $out, $nested );
                }
            } elseif ( is_scalar( $value ) ) {
                $str = wp_strip_all_tags( (string) $value );
                if ( $str !== '' ) {
                    $out[ $full_key ] = $str;
                }
            }
        }
        return $out;
    }

    /**
     * Return true if a meta key name suggests it may contain sensitive data.
     *
     * Matches case-insensitively against substrings that commonly appear in
     * keys holding credentials, PII, or internal tokens.
     * Developers can bypass this via the mescio_custom_meta filter.
     */
    private static function key_looks_sensitive( string $key ): bool {
        static $patterns = [
            'password', 'passwd', 'pwd',
            'secret',   'token',  'api_key', 'apikey', 'api_secret',
            'auth',     'oauth',  'bearer',  'credential',
            'private',  'private_key',
            'email',    'mail',
            'phone',    'mobile', 'tel',
            'address',  'street', 'postcode', 'zip',
            'vat',      'fiscal', 'tax_id',   'ssn', 'cf',
            'credit',   'card',   'iban',     'bic',
            'birth',    'dob',
            'ip_addr',  'user_agent',
        ];

        $lower = strtolower( $key );
        foreach ( $patterns as $pattern ) {
            if ( str_contains( $lower, $pattern ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Render a scalar value as an inline YAML value.
     * Booleans → true/false, numerics → unquoted, strings → double-quoted.
     */
    private static function yaml_value( $value ): string {
        if ( is_bool( $value ) ) return $value ? 'true' : 'false';
        if ( is_int( $value ) || is_float( $value ) ) return (string) $value;
        $str = (string) $value;
        // Numeric strings stay unquoted
        if ( is_numeric( $str ) ) return $str;
        return '"' . self::yaml_escape( $str ) . '"';
    }
}
