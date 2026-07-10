<?php
/**
 * LLMS.txt Endpoints
 *
 * Registers the /llms.txt and /llms-full.txt virtual URLs via WordPress
 * rewrite rules and serves their content following the llmstxt.org spec.
 *
 * @package Mescio_For_Agents
 */

defined( 'ABSPATH' ) || exit;

class Mescio_For_Agents_Llms {

    /** @var string Rewrite query var name. */
    const QUERY_VAR = 'mescio_llms_txt';

    /**
     * Language code extracted from the request URL (e.g. "en", "it").
     * Set by early_intercept() and used by resolve_translated_post() so we
     * never rely on WPML/Polylang's "current language" context, which is not
     * set when serving our custom endpoints outside normal WP routing.
     *
     * @var string|null  null = not yet detected, '' = no prefix in URL (default lang)
     */
    private static ?string $request_lang = null;

    // ── Rewrite plumbing ──────────────────────────────────────────────────────

    /**
     * Register the rewrite rule that maps:
     *   /llms.txt      → index.php?mescio_llms_txt=
     *   /llms-full.txt → index.php?mescio_llms_txt=-full
     *
     * Also registers a variant with a leading language prefix so that
     * multilingual sites using WPML, Polylang, or similar plugins that
     * prepend /it/, /en/, etc. to every URL still serve the files correctly.
     *
     * Called on `init` (every request) and from the activation hook.
     */
    public static function register_rewrite(): void {
        // Standard: /llms.txt and /llms-full.txt
        add_rewrite_rule( '^llms(|-full)\.txt$', 'index.php?' . self::QUERY_VAR . '=$matches[1]', 'top' );
        // Multilingual prefix: /it/llms.txt, /en/llms-full.txt, etc.
        add_rewrite_rule( '^[a-z]{2}(-[a-z]{2})?/llms(|-full)\.txt$', 'index.php?' . self::QUERY_VAR . '=$matches[2]', 'top' );
    }

    /** Query var used to pass the detected language to build_index/build_full. */
    const LANG_VAR = 'mescio_llms_lang';

    /**
     * Early intercept on `parse_request` for multilingual sites where
     * language plugins (WPML, Polylang) rewrite REQUEST_URI before our
     * rewrite rules run. Catches both /llms.txt and /it/llms.txt forms.
     *
     * Hooked on `parse_request` (priority 1, before language plugins).
     */
    public static function early_intercept(): void {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

        // Strip query string and surrounding slashes
        $path = trim( strtok( $uri, '?' ), '/' );

        // Extract optional language prefix like "it", "en", "pt-br" BEFORE stripping it.
        $lang = '';
        if ( preg_match( '#^([a-z]{2}(?:-[a-z]{2})?)/#i', $path, $m ) ) {
            $lang = strtolower( $m[1] );
        }

        // Strip the language prefix to get the bare filename.
        $path = preg_replace( '#^[a-z]{2}(-[a-z]{2})?/#i', '', $path );

        if ( $path === 'llms.txt' ) {
            set_query_var( self::QUERY_VAR, '' );
            if ( $lang ) set_query_var( self::LANG_VAR, $lang );
        } elseif ( $path === 'llms-full.txt' ) {
            set_query_var( self::QUERY_VAR, '-full' );
            if ( $lang ) set_query_var( self::LANG_VAR, $lang );
        }
    }

    /**
     * Expose the custom query var to WP_Query.
     */
    public static function add_query_var( array $vars ): array {
        $vars[] = self::QUERY_VAR;
        $vars[] = self::LANG_VAR;
        return $vars;
    }

    // ── Request handler ───────────────────────────────────────────────────────

    /**
     * Hooked on `template_redirect`. Detects our query var and outputs
     * the appropriate plain-text response, then exits.
     */
    public static function serve(): void {
        $variant = get_query_var( self::QUERY_VAR, null );

        // null = query var not set = not our request
        if ( $variant === null ) {
            return;
        }

        // Rate limiting
        if ( apply_filters( 'mescio_rate_limit_enabled', true ) ) {
            Mescio_For_Agents_Rate_Limiter::check_for_request();
        }

        // Validate: only '' (llms.txt) or '-full' (llms-full.txt) are valid
        $variant = sanitize_key( $variant );
        if ( ! in_array( $variant, [ '', '-full' ], true ) ) {
            wp_die( esc_html__( 'Invalid request.', 'mescio-for-agents' ), 400 );
        }

        $full = ( $variant === '-full' );

        // ── Pagination params (only relevant for llms-full.txt) ───────────────
        // Supports ?limit=N&offset=N for chunked RAG ingestion.
        // Defaults: limit = mescio_llms_full_txt_limit filter (100), offset = 0.
        $limit  = max( 1, min( 500, (int) ( $_GET['limit']  ?? 0 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
        $offset = max( 0, (int) ( $_GET['offset'] ?? 0 ) );             // phpcs:ignore WordPress.Security.NonceVerification
        // Use the filter default only when no explicit limit was passed
        if ( empty( $_GET['limit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
            $limit = (int) apply_filters( 'mescio_llms_full_txt_limit', 100 );
        }

        // ── Real Last-Modified from content ───────────────────────────────────
        // Use the most recently modified published post instead of time(),
        // so the header actually reflects when the content changed.
        $enabled_types   = (array) get_option( 'mescio_post_types', Mescio_For_Agents::DEFAULT_POST_TYPES );
        $latest_post     = get_posts( [
            'post_type'      => $enabled_types,
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'orderby'        => 'modified',
            'order'          => 'DESC',
        ] );
        $last_modified_ts = ! empty( $latest_post )
            ? strtotime( $latest_post[0]->post_modified_gmt )
            : time();
        $last_modified_str = gmdate( 'D, d M Y H:i:s', $last_modified_ts ) . ' GMT';

        // ── ETag (content hash) — compute body lazily after 304 check ─────────
        // We need the body to compute the ETag, but we also want to skip
        // building it entirely if the client sends a matching If-None-Match.
        // Strategy: compute a cheap "fingerprint" from the Last-Modified
        // timestamp for the If-Modified-Since check first; build the body
        // (and real ETag) only when we know we must send a 200.

        // Check If-Modified-Since (timestamp-based)
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $if_modified_since = isset( $_SERVER['HTTP_IF_MODIFIED_SINCE'] )
            ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_MODIFIED_SINCE'] ) )
            : '';
        if ( $if_modified_since ) {
            $client_ts = strtotime( $if_modified_since );
            if ( $client_ts && $client_ts >= $last_modified_ts ) {
                // Content not changed since client's cached copy → 304
                header( 'Last-Modified: ' . $last_modified_str );
                header( 'Cache-Control: public, max-age=3600' );
                status_header( 304 );
                exit;
            }
        }

        // Build body now (needed for ETag and response)
        $body = $full ? self::build_full( $limit, $offset ) : self::build_index();
        $etag = '"' . md5( $body ) . '"';

        // Check If-None-Match (ETag-based — more precise than timestamp)
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $if_none_match = isset( $_SERVER['HTTP_IF_NONE_MATCH'] )
            ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) )
            : '';
        if ( $if_none_match ) {
            // Handle both exact match and weak ETags (W/"...")
            $client_etag = trim( str_replace( 'W/', '', $if_none_match ) );
            if ( $client_etag === $etag ) {
                header( 'ETag: ' . $etag );
                header( 'Last-Modified: ' . $last_modified_str );
                header( 'Cache-Control: public, max-age=3600' );
                status_header( 304 );
                exit;
            }
        }

        // ── Full 200 response ─────────────────────────────────────────────────
        header( 'Content-Type: text/plain; charset=utf-8' );
        header( 'Vary: Accept-Encoding' );
        Mescio_For_Agents_Content_Signals::emit_header();
        Mescio_For_Agents_Link_Headers::emit();
        header( 'X-Markdown-Tokens: ' . Mescio_For_Agents_Markdown::estimate_tokens( $body ) );
        header( 'X-LLMS-Version: ' . Mescio_For_Agents::VERSION );
        header( 'X-LLMS-Plugin: mescio-for-agents' );
        // X-LLMS-Generated reflects the content timestamp, not the wall clock,
        // so it stays stable across repeated requests on the same content.
        header( 'X-LLMS-Generated: ' . gmdate( 'c', $last_modified_ts ) );
        if ( $full ) {
            // Pagination info — lets clients know how to request the next chunk
            $enabled_types = (array) get_option( 'mescio_post_types', Mescio_For_Agents::DEFAULT_POST_TYPES );
            $total_posts   = (int) ( new WP_Query( [
                'post_type'      => $enabled_types,
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'fields'         => 'ids',
            ] ) )->found_posts;
            header( 'X-LLMS-Total-Posts: ' . $total_posts );
            header( 'X-LLMS-Limit: ' . $limit );
            header( 'X-LLMS-Offset: ' . $offset );
            $next_offset = $offset + $limit;
            if ( $next_offset < $total_posts ) {
                header( 'X-LLMS-Next: ' . esc_url_raw( home_url( '/llms-full.txt?limit=' . $limit . '&offset=' . $next_offset ) ) );
            }
        }
        header( 'ETag: ' . $etag );
        header( 'Last-Modified: ' . $last_modified_str );
        header( 'X-Robots-Tag: noindex' );
        header( 'Cache-Control: public, max-age=3600' );
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput -- plain-text Markdown, not HTML
        exit;
    }

    // ── Builders ──────────────────────────────────────────────────────────────

    /**
     * Build /llms.txt — index with annotated links per the llmstxt.org spec.
     *
     * @return string
     */
    public static function build_index(): string {
        $site_name = get_bloginfo( 'name' );
        $site_desc = get_bloginfo( 'description' );
        $site_url  = home_url( '/' );
        $lang      = strtolower( explode( '_', get_locale() )[0] );

        $lines   = [];
        $lines[] = '# ' . $site_name;
        $lines[] = '';
        $lines[] = '> ' . ( $site_desc ?: 'A WordPress-powered website.' );
        $lines[] = '';
        $lines[] = 'Language: ' . $lang;
        $lines[] = 'URL: ' . $site_url;
        $lines[] = '';
        $lines[] = 'All pages on this site are available as clean Markdown by adding the header `Accept: text/markdown` to any HTTP request.';
        $lines[] = 'REST API: ' . rest_url( 'mescio-for-agents/v1/markdown?url={page_url}' );
        $lines[] = '';

        $enabled_types = (array) get_option( 'mescio_post_types', Mescio_For_Agents::DEFAULT_POST_TYPES );

        // ── Pages ─────────────────────────────────────────────────────────────
        if ( in_array( 'page', $enabled_types, true ) ) {
            $pages = get_posts( [
                'post_type'      => 'page',
                'post_status'    => 'publish',
                'posts_per_page' => 50,
                'orderby'        => 'menu_order',
                'order'          => 'ASC',
            ] );
            if ( $pages ) {
                $lines[] = '## Pages';
                $lines[] = '';
                foreach ( $pages as $page ) {
                    $page    = self::resolve_translated_post( $page );
                    $desc    = Mescio_For_Agents_Markdown::get_excerpt( $page );
                    $lines[] = '- [' . get_the_title( $page ) . '](' . get_permalink( $page->ID ) . ')'
                        . ( $desc ? ': ' . $desc : '' );
                }
                $lines[] = '';
            }
        }

        // ── Posts ─────────────────────────────────────────────────────────────
        if ( in_array( 'post', $enabled_types, true ) ) {
            $posts = get_posts( [
                'post_type'      => 'post',
                'post_status'    => 'publish',
                'posts_per_page' => apply_filters( 'mescio_llms_txt_posts_limit', 50 ),
                'orderby'        => 'date',
                'order'          => 'DESC',
            ] );
            if ( $posts ) {
                $lines[] = '## Blog Posts';
                $lines[] = '';
                foreach ( $posts as $post ) {
                    $post    = self::resolve_translated_post( $post );
                    $desc    = Mescio_For_Agents_Markdown::get_excerpt( $post );
                    $date    = get_the_date( 'Y-m-d', $post );
                    $lines[] = '- [' . get_the_title( $post ) . '](' . get_permalink( $post->ID ) . ')'
                        . ' (' . $date . ')'
                        . ( $desc ? ': ' . $desc : '' );
                }
                $lines[] = '';
            }
        }

        // ── WooCommerce Products ──────────────────────────────────────────────
        if ( in_array( 'product', $enabled_types, true ) && function_exists( 'wc_get_product' ) ) {
            $products = get_posts( [
                'post_type'      => 'product',
                'post_status'    => 'publish',
                'posts_per_page' => apply_filters( 'mescio_llms_txt_products_limit', 100 ),
                'orderby'        => 'date',
                'order'          => 'DESC',
            ] );
            if ( $products ) {
                $by_cat = [];
                foreach ( $products as $product ) {
                    $product = self::resolve_translated_post( $product );
                    $cats    = get_the_terms( $product->ID, 'product_cat' );
                    $cat     = ( $cats && ! is_wp_error( $cats ) ) ? $cats[0]->name : 'Products';
                    $by_cat[ $cat ][] = $product;
                }
                $lines[] = '## Products';
                $lines[] = '';
                foreach ( $by_cat as $cat_name => $cat_products ) {
                    $lines[] = '### ' . $cat_name;
                    $lines[] = '';
                    foreach ( $cat_products as $product ) {
                        $wc      = wc_get_product( $product->ID );
                        $price   = $wc ? ' — ' . wp_strip_all_tags( $wc->get_price_html() ) : '';
                        $stock   = $wc ? ( $wc->is_in_stock() ? ' [in stock]' : ' [out of stock]' ) : '';
                        $desc    = Mescio_For_Agents_Markdown::get_excerpt( $product );
                        $lines[] = '- [' . get_the_title( $product ) . '](' . get_permalink( $product->ID ) . ')'
                            . $price . $stock
                            . ( $desc ? ': ' . $desc : '' );
                    }
                    $lines[] = '';
                }
            }
        }

        // ── Custom post types ─────────────────────────────────────────────────
        $custom_types = array_diff( $enabled_types, [ 'post', 'page', 'product' ] );
        foreach ( $custom_types as $cpt ) {
            $cpt_obj = get_post_type_object( $cpt );
            if ( ! $cpt_obj ) {
                continue;
            }
            $cpt_posts = get_posts( [
                'post_type'      => $cpt,
                'post_status'    => 'publish',
                'posts_per_page' => 50,
                'orderby'        => 'date',
                'order'          => 'DESC',
            ] );
            if ( ! $cpt_posts ) {
                continue;
            }
            $lines[] = '## ' . $cpt_obj->label;
            $lines[] = '';
            foreach ( $cpt_posts as $cpt_post ) {
                $cpt_post = self::resolve_translated_post( $cpt_post );
                $desc     = Mescio_For_Agents_Markdown::get_excerpt( $cpt_post );
                $lines[]  = '- [' . get_the_title( $cpt_post ) . '](' . get_permalink( $cpt_post->ID ) . ')'
                    . ( $desc ? ': ' . $desc : '' );
            }
            $lines[] = '';
        }

        return implode( "\n", $lines );
    }

    /**
     * Given a post in the default language, return its translated version
     * matching the current language context.
     *
     * Priority:
     *   1. Language detected from the request URL (e.g. /en/llms.txt → "en"),
     *      stored in the mescio_llms_lang query var by early_intercept().
     *   2. WPML current language.
     *   3. Polylang current language.
     *
     * Falls back to the original post if no translation is found.
     */
    private static function resolve_translated_post( WP_Post $post ): WP_Post {
        // 1. Language from request URL (most reliable on llms.txt requests).
        $url_lang = sanitize_key( (string) get_query_var( self::LANG_VAR, '' ) );

        // Helper: try WPML with a given lang code.
        $try_wpml = static function ( int $id, string $type, string $lang ): ?WP_Post {
            if ( ! function_exists( 'icl_object_id' ) ) return null;
            $tid = icl_object_id( $id, $type, false, $lang );
            if ( $tid && $tid !== $id ) {
                $p = get_post( $tid );
                if ( $p instanceof WP_Post ) return $p;
            }
            return null;
        };

        // Helper: try Polylang with a given lang code.
        $try_pll = static function ( int $id, string $lang ): ?WP_Post {
            if ( ! function_exists( 'pll_get_post' ) ) return null;
            $tid = pll_get_post( $id, $lang );
            if ( $tid && $tid !== $id ) {
                $p = get_post( $tid );
                if ( $p instanceof WP_Post ) return $p;
            }
            return null;
        };

        // Try URL-detected language first.
        if ( $url_lang ) {
            $p = $try_wpml( $post->ID, $post->post_type, $url_lang )
              ?? $try_pll( $post->ID, $url_lang );
            if ( $p ) return $p;
        }

        // Fallback: ask the language plugin for its current language context.
        // WPML
        if ( function_exists( 'icl_object_id' ) ) {
            $lang = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
            if ( $lang ) {
                $p = $try_wpml( $post->ID, $post->post_type, $lang );
                if ( $p ) return $p;
            }
        }
        // Polylang
        if ( function_exists( 'pll_current_language' ) ) {
            $lang = pll_current_language( 'slug' );
            if ( $lang ) {
                $p = $try_pll( $post->ID, $lang );
                if ( $p ) return $p;
            }
        }

        return $post;
    }

    /**
     * Build /llms-full.txt — index + full Markdown body for every post.
     * Useful for RAG pipelines that want all content in a single request.
     *
     * @param int $limit  Max number of posts to include (default: mescio_llms_full_txt_limit filter).
     * @param int $offset Number of posts to skip (for pagination).
     * @return string
     */
    public static function build_full( int $limit = 0, int $offset = 0 ): string {
        if ( $limit === 0 ) {
            $limit = (int) apply_filters( 'mescio_llms_full_txt_limit', 100 );
        }

        $index   = self::build_index();
        $lines   = [ $index, '', '---', '', '# Full Content', '' ];

        if ( $offset > 0 ) {
            $lines[] = '<!-- offset: ' . $offset . ', limit: ' . $limit . ' -->';
            $lines[] = '';
        }

        $enabled_types = (array) get_option( 'mescio_post_types', Mescio_For_Agents::DEFAULT_POST_TYPES );

        $all_posts = get_posts( [
            'post_type'      => $enabled_types,
            'post_status'    => 'publish',
            'posts_per_page' => $limit,
            'offset'         => $offset,
            'orderby'        => 'date',
            'order'          => 'DESC',
        ] );

        foreach ( $all_posts as $post ) {
            $post    = self::resolve_translated_post( $post );
            $lines[] = Mescio_For_Agents_Markdown::post_to_markdown( $post );
            $lines[] = '';
            $lines[] = '---';
            $lines[] = '';
        }

        return implode( "\n", $lines );
    }
}
