<?php
/**
 * Plugin Name:       Mescio for Agents
 * Plugin URI:        https://wordpress.org/plugins/mescio-for-agents/
 * Description:       Mescio for Agents serves your posts, pages and WooCommerce products as clean Markdown to AI agents and GPT crawlers — using HTTP content negotiation (Accept: text/markdown). Human visitors never notice a thing.
 * Version:           1.6.9
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Mescio
 * Author URI:        https://mescio.it/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mescio-for-agents
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

// ── Autoload modules ──────────────────────────────────────────────────────────

require_once __DIR__ . '/includes/class-multilingual.php';
require_once __DIR__ . '/includes/class-markdown-generator.php';
require_once __DIR__ . '/includes/class-llms-endpoints.php';
require_once __DIR__ . '/includes/class-rest-api.php';
require_once __DIR__ . '/includes/class-agents-txt.php';
require_once __DIR__ . '/includes/class-rate-limiter.php';
require_once __DIR__ . '/includes/class-admin.php';
require_once __DIR__ . '/includes/class-content-signals.php';
require_once __DIR__ . '/includes/class-link-headers.php';

// ── Activation / deactivation hooks ──────────────────────────────────────────

register_activation_hook( __FILE__, static function (): void {
    Mescio_For_Agents_Llms::register_rewrite();
    Mescio_For_Agents_Agents_Txt::register_rewrite();
    flush_rewrite_rules();
} );

register_deactivation_hook( __FILE__, static function (): void {
    flush_rewrite_rules();
} );

// ── Bootstrap ─────────────────────────────────────────────────────────────────

add_action( 'init', [ 'Mescio_For_Agents', 'init' ] );

/**
 * Core plugin class.
 *
 * Acts as a thin coordinator: owns global constants and wires WordPress hooks
 * to the specialised module classes.
 */
class Mescio_For_Agents {

    /** Plugin version — must match the Version header above. */
    const VERSION = '1.6.9';

    /** Post types served by default (filterable via mescio_enabled_post_types). */
    const DEFAULT_POST_TYPES = [ 'post', 'page', 'product' ];

    public static function init(): void {
        // i18n
        load_plugin_textdomain(
            'mescio-for-agents',
            false,
            dirname( plugin_basename( __FILE__ ) ) . '/languages'
        );

        // Content negotiation (Accept: text/markdown on any singular).
        // Using template_redirect (fires after full WP routing, including WPML/Polylang)
        // ensures is_singular() is reliable on multilingual sites.
        add_action( 'template_redirect', [ __CLASS__, 'maybe_serve_markdown' ], 1 );

        // REST API
        add_action( 'rest_api_init', [ 'Mescio_For_Agents_Rest', 'register_routes' ] );
        add_filter( 'rest_pre_dispatch',  [ __CLASS__, 'rest_rate_limit' ], 10, 3 );
        add_filter( 'rest_post_dispatch', [ __CLASS__, 'rest_429_headers' ], 10, 3 );

        // Content Signals: robots.txt directive
        add_filter( 'robots_txt', [ 'Mescio_For_Agents_Content_Signals', 'append_to_robots' ], 10, 2 );

        // Link headers (RFC 8288): discovery on homepage — wp_headers is more reliable than send_headers with caches/CDN
        add_filter( 'wp_headers', [ 'Mescio_For_Agents_Link_Headers', 'filter_wp_headers' ] );

        // llms.txt / llms-full.txt
        Mescio_For_Agents_Llms::register_rewrite();
        add_filter( 'query_vars',         [ 'Mescio_For_Agents_Llms', 'add_query_var' ] );
        add_action( 'template_redirect',  [ 'Mescio_For_Agents_Llms', 'serve' ] );
        // Early intercept for multilingual sites (WPML, Polylang) — priority 1
        add_action( 'parse_request',      [ 'Mescio_For_Agents_Llms', 'early_intercept' ], 1 );

        // agents.txt (IETF draft-srijal-agents-policy-00)
        Mescio_For_Agents_Agents_Txt::register_rewrite();
        add_filter( 'query_vars',        [ 'Mescio_For_Agents_Agents_Txt', 'add_query_var' ] );
        add_action( 'template_redirect', [ 'Mescio_For_Agents_Agents_Txt', 'serve' ] );

        // Admin
        add_action( 'admin_menu',    [ 'Mescio_For_Agents_Admin', 'register_menu' ] );
        add_action( 'admin_init',    [ 'Mescio_For_Agents_Admin', 'register_settings' ] );
        add_action( 'add_meta_boxes', [ 'Mescio_For_Agents_Admin', 'register_metabox' ] );
        add_action( 'save_post',     [ 'Mescio_For_Agents_Admin', 'save_metabox' ] );
    }

    /**
     * HTTP content negotiation handler.
     *
     * When a singular page is requested with `Accept: text/markdown`, serve the
     * post content as clean Markdown with appropriate response headers, then exit.
     * Browser requests (no text/markdown in Accept) fall through untouched.
     */
    public static function maybe_serve_markdown(): void {
        if ( ! self::client_accepts_markdown() ) {
            return;
        }

        // Primary path: standard singular page resolved by WP_Query.
        $post = null;
        if ( is_singular() ) {
            $queried = get_queried_object();
            if ( $queried instanceof WP_Post ) {
                $post = $queried;
            }
        }

        // Fallback for multilingual sites (WPML, Polylang, TranslatePress):
        // language plugins may redirect/rewrite the URL so WP_Query does not
        // resolve the page as singular. Resolve the post from REQUEST_URI directly.
        if ( ! $post ) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
            $uri      = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
            $full_url = home_url( strtok( $uri, '?' ) );
            $post_id  = url_to_postid( $full_url );
            if ( $post_id ) {
                $post = get_post( $post_id );
            }
        }

        if ( ! ( $post instanceof WP_Post ) ) {
            return;
        }

        $enabled_types = apply_filters(
            'mescio_enabled_post_types',
            (array) get_option( 'mescio_post_types', self::DEFAULT_POST_TYPES )
        );
        if ( ! in_array( $post->post_type, $enabled_types, true ) ) {
            return;
        }

        $markdown = Mescio_For_Agents_Markdown::post_to_markdown( $post );
        $tokens   = Mescio_For_Agents_Markdown::estimate_tokens( $markdown );
        $lang     = Mescio_For_Agents_I18n::detect_post_language( $post );

        header( 'Content-Type: text/markdown; charset=utf-8' );
        header( 'Content-Language: ' . $lang );
        header( 'Vary: Accept' );
        header( 'X-Markdown-Tokens: ' . $tokens );
        Mescio_For_Agents_Content_Signals::emit_header();
        Mescio_For_Agents_Link_Headers::emit( get_permalink( $post->ID ) );
        header( 'X-Robots-Tag: noindex' );

        $translations = Mescio_For_Agents_I18n::get_available_translations( $post );
        if ( ! empty( $translations ) ) {
            header( 'X-Languages: ' . implode( ', ', array_keys( $translations ) ) );
            foreach ( $translations as $lang_code => $url ) {
                header( 'Link: <' . $url . '>; rel="alternate"; hreflang="' . $lang_code . '"', false );
            }
        }

        // Output raw Markdown — plain text, not HTML. wp_check_invalid_utf8() ensures clean UTF-8 output.
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown is plain text, not HTML
        echo wp_check_invalid_utf8( $markdown );
        exit;
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * REST rate limiting via rest_pre_dispatch filter.
     * Only fires for our own namespace. Returns null to let WP continue normally.
     *
     * @param mixed            $result  Existing result (null = continue)
     * @param WP_REST_Server   $server
     * @param WP_REST_Request  $request
     * @return mixed  null on pass, WP_Error on 429
     */
    public static function rest_rate_limit( $result, $server, $request ) {
        if ( $result !== null ) return $result; // already handled upstream

        // Only apply to our namespace
        $route = $request->get_route();
        if ( ! str_starts_with( $route, '/mescio-for-agents/' ) ) {
            return null;
        }

        if ( ! apply_filters( 'mescio_rate_limit_enabled', true ) ) {
            return null;
        }

        $group = str_contains( $route, '/search' )
            ? Mescio_For_Agents_Rate_Limiter::GROUP_HEAVY
            : Mescio_For_Agents_Rate_Limiter::GROUP_REST;

        // Delegates to Rate_Limiter::check_for_rest() — burst guard + sustained limit.
        return Mescio_For_Agents_Rate_Limiter::check_for_rest( $group );
    }

    /**
     * Inject Retry-After and X-RateLimit-* headers on 429 REST responses.
     */
    public static function rest_429_headers( $response, $server, $request ) {
        if ( ! ( $response instanceof WP_REST_Response ) || $response->get_status() !== 429 ) {
            return $response;
        }
        $data        = $response->get_data();
        $retry_after = isset( $data['additional_data'][0]['retry_after'] )
            ? (int) $data['additional_data'][0]['retry_after'] : 60;
        $response->header( 'Retry-After',          (string) $retry_after );
        $response->header( 'X-RateLimit-Remaining', '0' );
        $response->header( 'X-RateLimit-Reset',    (string) ( time() + $retry_after ) );
        return $response;
    }

    /**
     * Parse the Accept header and return true if the client explicitly
     * requests text/markdown with q > 0.
     */
    private static function client_accepts_markdown(): bool {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $accept = isset( $_SERVER['HTTP_ACCEPT'] )
            ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_ACCEPT'] ) )
            : '';
        if ( empty( $accept ) ) {
            return false;
        }
        foreach ( explode( ',', $accept ) as $part ) {
            $part       = trim( $part );
            $media_type = strtolower( trim( explode( ';', $part )[0] ) );
            // Skip entries with explicit q=0
            if ( preg_match( '/;\s*q\s*=\s*0(?:\.0+)?(?:;|$)/i', $part ) ) {
                continue;
            }
            if ( $media_type === 'text/markdown' ) {
                return true;
            }
        }
        return false;
    }
}
