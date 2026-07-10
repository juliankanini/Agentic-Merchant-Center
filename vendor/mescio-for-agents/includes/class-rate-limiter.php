<?php
/**
 * Rate Limiter
 *
 * Per-IP rate limiting for all Mescio endpoints. Uses WordPress transients
 * as backend — no external dependencies, works on any hosting.
 *
 * Two-layer protection:
 *
 *   Layer 1 — Burst guard (BURST_WINDOW seconds, very tight):
 *     Any IP sending more than BURST_LIMIT requests in BURST_WINDOW seconds
 *     is auto-blocked for BLOCK_DURATION seconds. The block is stored in a
 *     separate transient checked before any further processing.
 *
 *   Layer 2 — Sustained rate limits (60-second window):
 *     - llms-full.txt  : 10  req / 60 s
 *     - REST /search   : 20  req / 60 s
 *     - REST other     : 30  req / 60 s
 *     - Default        : 60  req / 60 s
 *
 * All thresholds are filterable. To disable entirely:
 *   add_filter( 'mescio_rate_limit_enabled', '__return_false' );
 *
 * NOTE: application-level protection only. Volumetric DDoS must be handled
 * at Nginx/Cloudflare level — PHP cannot defend against floods that exhaust
 * the webserver connection pool before WordPress boots.
 *
 * @package Mescio_For_Agents
 */

defined( 'ABSPATH' ) || exit;

class Mescio_For_Agents_Rate_Limiter {

    const GROUP_FULL    = 'llms_full';
    const GROUP_HEAVY   = 'heavy';
    const GROUP_REST    = 'rest';
    const GROUP_DEFAULT = 'default';

    /** Max requests in BURST_WINDOW seconds before auto-block. Filterable via mescio_burst_limit. */
    const BURST_LIMIT    = 20;
    /** Burst detection window in seconds. Filterable via mescio_burst_window. */
    const BURST_WINDOW   = 5;
    /** How long (seconds) to block an IP after burst detected. Filterable via mescio_block_duration. */
    const BLOCK_DURATION = 600;

    // ── Public API ────────────────────────────────────────────────────────────

    /** Full two-layer check. Sends 429 + exits if exceeded (non-REST context). */
    public static function check( string $group = self::GROUP_DEFAULT ): void {
        $ip = self::get_ip();
        self::check_burst( $ip );

        $rules  = self::get_rules();
        $rule   = $rules[ $group ] ?? $rules[ self::GROUP_DEFAULT ];
        $window = (int) $rule['window'];
        $limit  = (int) $rule['limit'];
        $key    = 'mescio_rl_' . $group . '_' . md5( $ip );
        $count  = (int) get_transient( $key );

        if ( $count >= $limit ) {
            self::send_429( $window, $limit );
        }
        set_transient( $key, max( 1, $count + 1 ), $window );
    }

    /** Identify group for current request and call check(). */
    public static function check_for_request(): void {
        self::check( self::identify_group() );
    }

    /**
     * REST variant: returns null on pass, WP_Error on 429.
     * Cannot exit() inside a filter.
     *
     * @return null|WP_Error
     */
    public static function check_for_rest( string $group = self::GROUP_REST ) {
        $ip          = self::get_ip();
        $burst_error = self::check_burst_rest( $ip );
        if ( $burst_error instanceof WP_Error ) {
            return $burst_error;
        }

        $rules  = self::get_rules();
        $rule   = $rules[ $group ] ?? $rules[ self::GROUP_DEFAULT ];
        $window = (int) $rule['window'];
        $limit  = (int) $rule['limit'];
        $key    = 'mescio_rl_' . $group . '_' . md5( $ip );
        $count  = (int) get_transient( $key );

        if ( $count >= $limit ) {
            return self::make_429_error( $window, $limit, false );
        }
        set_transient( $key, max( 1, $count + 1 ), $window );
        return null;
    }

    // ── Rules ─────────────────────────────────────────────────────────────────

    /** @return array<string, array{limit:int, window:int}> */
    public static function get_rules(): array {
        $defaults = [
            self::GROUP_FULL    => [ 'limit' => 10,  'window' => 60 ],
            self::GROUP_HEAVY   => [ 'limit' => 20,  'window' => 60 ],
            self::GROUP_REST    => [ 'limit' => 30,  'window' => 60 ],
            self::GROUP_DEFAULT => [ 'limit' => 60,  'window' => 60 ],
        ];
        return (array) apply_filters( 'mescio_rate_limit_rules', $defaults );
    }

    // ── Burst protection ──────────────────────────────────────────────────────

    private static function check_burst( string $ip ): void {
        $block_key = 'mescio_block_' . md5( $ip );
        if ( get_transient( $block_key ) ) {
            self::send_429( (int) apply_filters( 'mescio_block_duration', self::BLOCK_DURATION ), 0, true );
        }

        $burst_limit  = (int) apply_filters( 'mescio_burst_limit',  self::BURST_LIMIT );
        $burst_window = (int) apply_filters( 'mescio_burst_window', self::BURST_WINDOW );
        $burst_key    = 'mescio_burst_' . md5( $ip );
        $burst_count  = (int) get_transient( $burst_key );

        if ( $burst_count >= $burst_limit ) {
            $block_dur = (int) apply_filters( 'mescio_block_duration', self::BLOCK_DURATION );
            set_transient( $block_key, 1, $block_dur );
            self::send_429( $block_dur, $burst_limit, true );
        }
        set_transient( $burst_key, max( 1, $burst_count + 1 ), $burst_window );
    }

    /** @return null|WP_Error */
    private static function check_burst_rest( string $ip ) {
        $block_key = 'mescio_block_' . md5( $ip );
        if ( get_transient( $block_key ) ) {
            return self::make_429_error( (int) apply_filters( 'mescio_block_duration', self::BLOCK_DURATION ), 0, true );
        }

        $burst_limit  = (int) apply_filters( 'mescio_burst_limit',  self::BURST_LIMIT );
        $burst_window = (int) apply_filters( 'mescio_burst_window', self::BURST_WINDOW );
        $burst_key    = 'mescio_burst_' . md5( $ip );
        $burst_count  = (int) get_transient( $burst_key );

        if ( $burst_count >= $burst_limit ) {
            $block_dur = (int) apply_filters( 'mescio_block_duration', self::BLOCK_DURATION );
            set_transient( $block_key, 1, $block_dur );
            return self::make_429_error( $block_dur, $burst_limit, true );
        }
        set_transient( $burst_key, max( 1, $burst_count + 1 ), $burst_window );
        return null;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private static function identify_group(): string {
        if ( get_query_var( Mescio_For_Agents_Llms::QUERY_VAR ) === '-full' ) {
            return self::GROUP_FULL;
        }
        if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
            $route = $GLOBALS['wp']->query_vars['rest_route'] ?? '';
            return str_contains( $route, '/search' ) ? self::GROUP_HEAVY : self::GROUP_REST;
        }
        return self::GROUP_DEFAULT;
    }

    public static function get_ip(): string {
        foreach ( [ 'HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR' ] as $h ) {
            $raw = isset( $_SERVER[ $h ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $h ] ) ) : '';
            if ( ! $raw ) continue;
            $ip = trim( explode( ',', $raw )[0] );
            if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) return $ip;
        }
        return '0.0.0.0';
    }

    private static function send_429( int $retry_after, int $limit, bool $blocked = false ): void {
        http_response_code( 429 );
        header( 'Content-Type: text/plain; charset=utf-8' );
        header( 'Retry-After: ' . $retry_after );
        header( 'X-RateLimit-Remaining: 0' );
        header( 'X-RateLimit-Reset: ' . ( time() + $retry_after ) );
        if ( $limit > 0 ) header( 'X-RateLimit-Limit: ' . $limit );
        // phpcs:ignore WordPress.Security.EscapeOutput
        echo $blocked
            ? 'Too many requests. Your IP has been temporarily blocked. Please wait ' . $retry_after . ' seconds.'
            : 'Too many requests. Please wait ' . $retry_after . ' seconds before retrying.';
        exit;
    }

    private static function make_429_error( int $retry_after, int $limit, bool $blocked ): WP_Error {
        return new WP_Error(
            'mescio_rate_limit',
            $blocked
                ? 'Too many requests. Your IP has been temporarily blocked. Please wait ' . $retry_after . ' seconds.'
                : 'Too many requests. Please wait ' . $retry_after . ' seconds before retrying.',
            [ 'status' => 429, 'retry_after' => $retry_after, 'limit' => $limit ?: null, 'remaining' => 0 ]
        );
    }
}
