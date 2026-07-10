<?php
/**
 * Link Headers (RFC 8288)
 *
 * Publishes HTTP Link headers on key responses so AI agents and crawlers
 * can discover the plugin's endpoints without prior knowledge of the site.
 *
 * Headers emitted on the homepage (and optionally on every page):
 *
 *   Link: </llms.txt>; rel="describedby"; type="text/plain"
 *     → Points to the llms.txt index (llmstxt.org spec)
 *
 *   Link: </llms-full.txt>; rel="describedby"; type="text/plain"
 *     → Points to the full content dump for RAG pipelines
 *
 *   Link: </wp-json/mescio-for-agents/v1/openapi>; rel="service-desc"; type="application/json"
 *     → Points to the OpenAPI 3.1 schema (RFC 9727 §3 — service-desc)
 *
 *   Link: </agents.txt>; rel="https://isitagentready.com/rel/agent-policy"
 *     → Points to the agents.txt access policy (IETF draft-srijal-agents-policy)
 *
 * On Markdown responses (Accept: text/markdown) the same links are emitted
 * plus a self-referencing canonical link.
 *
 * Developers can filter the links array:
 *   add_filter( 'mescio_link_headers', function( $links ) {
 *       $links[] = [ 'url' => '/my-api', 'rel' => 'service-doc' ];
 *       return $links;
 *   } );
 *
 * To disable entirely:
 *   add_filter( 'mescio_link_headers_enabled', '__return_false' );
 *
 * @package Mescio_For_Agents
 */

defined( 'ABSPATH' ) || exit;

class Mescio_For_Agents_Link_Headers {

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Emit Link headers for discovery endpoints.
     * Call this from serve() methods and REST callbacks.
     *
     * @param string|null $self_url  If provided, also emits a self-referencing canonical link.
     */
    public static function emit( ?string $self_url = null ): void {
        if ( ! apply_filters( 'mescio_link_headers_enabled', true ) ) {
            return;
        }
        foreach ( self::build_links( $self_url ) as $link ) {
            header( self::format( $link ), false ); // false = allow multiple Link headers
        }
    }

    /**
     * Hook on `send_headers` (fires on every WP request before output).
     * Emits Link headers on the homepage and front page only.
     */
    public static function on_send_headers(): void {
        if ( ! apply_filters( 'mescio_link_headers_enabled', true ) ) {
            return;
        }
        // Only on the homepage / front page (is_home() or is_front_page())
        // is_home() / is_front_page() are not reliable this early;
        // we check the request URI instead.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $path = trim( strtok( $uri, '?' ), '/' );
        // Emit only on root and common homepage paths
        if ( $path !== '' && ! preg_match( '#^(index\.php)?$#', $path ) ) {
            return;
        }
        foreach ( self::build_links() as $link ) {
            header( self::format( $link ), false );
        }
    }

    /**
     * Build the full array of Link header definitions.
     *
     * Each entry: [ 'url' => string, 'rel' => string, 'type' => string|null ]
     *
     * @param string|null $self_url  Optional canonical self URL.
     * @return array<int, array{url:string, rel:string, type?:string}>
     */
    public static function build_links( ?string $self_url = null ): array {
        $home = untrailingslashit( home_url() );

        $links = [
            // RFC 9727 — API catalog discovery
            [
                'url'  => $home . '/.well-known/api-catalog',
                'rel'  => 'api-catalog',
                'type' => 'application/linkset+json',
            ],
            // RFC 9727 — machine-readable OpenAPI schema (service-desc) + human/agent doc (service-doc)
            [
                'url'  => rest_url( 'mescio-for-agents/v1/openapi' ),
                'rel'  => 'service-desc',
                'type' => 'application/vnd.oai.openapi+json',
            ],
            [
                'url'  => rest_url( 'mescio-for-agents/v1/openapi' ),
                'rel'  => 'service-doc',
                'type' => 'application/json',
            ],
            // llmstxt.org — content index for RAG pipelines
            [
                'url'  => $home . '/llms.txt',
                'rel'  => 'describedby',
                'type' => 'text/plain',
            ],
            [
                'url'  => $home . '/llms-full.txt',
                'rel'  => 'describedby',
                'type' => 'text/plain',
            ],
            // IETF draft-srijal-agents-policy — agent access policy
            [
                'url' => $home . '/agents.txt',
                'rel' => 'https://isitagentready.com/rel/agent-policy',
            ],
        ];

        // Self-referencing canonical (only on Markdown / REST responses)
        if ( $self_url ) {
            array_unshift( $links, [
                'url' => $self_url,
                'rel' => 'canonical',
            ] );
        }

        return (array) apply_filters( 'mescio_link_headers', $links, $self_url );
    }

    /**
     * Filter `wp_headers` to inject Link headers on the homepage.
     *
     * More reliable than `send_headers` action with caches and CDNs because
     * WordPress passes headers through this filter before sending them,
     * allowing other plugins and caching layers to see them correctly.
     *
     * @param array<string,string> $headers  Existing headers array.
     * @return array<string,string>
     */
    public static function filter_wp_headers( array $headers ): array {
        if ( ! apply_filters( 'mescio_link_headers_enabled', true ) ) {
            return $headers;
        }

        // Only on homepage / front page
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
        $uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
        $path = trim( strtok( $uri, '?' ), '/' );
        if ( $path !== '' && ! preg_match( '#^(index\.php)?$#', $path ) ) {
            return $headers;
        }

        $values = [];
        foreach ( self::build_links() as $link ) {
            $value = '<' . esc_url_raw( $link['url'] ) . '>; rel="' . esc_attr( $link['rel'] ) . '"';
            if ( ! empty( $link['type'] ) ) {
                $value .= '; type="' . esc_attr( $link['type'] ) . '"';
            }
            $values[] = $value;
        }

        if ( ! empty( $values ) ) {
            if ( isset( $headers['Link'] ) && $headers['Link'] ) {
                $headers['Link'] .= ', ' . implode( ', ', $values );
            } else {
                $headers['Link'] = implode( ', ', $values );
            }
        }

        return $headers;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Format a link definition as a Link header string.
     *
     * @param array{url:string, rel:string, type?:string} $link
     * @return string  e.g. 'Link: </llms.txt>; rel="describedby"; type="text/plain"'
     */
    private static function format( array $link ): string {
        $value = '<' . esc_url_raw( $link['url'] ) . '>; rel="' . esc_attr( $link['rel'] ) . '"';
        if ( ! empty( $link['type'] ) ) {
            $value .= '; type="' . esc_attr( $link['type'] ) . '"';
        }
        return 'Link: ' . $value;
    }
}
