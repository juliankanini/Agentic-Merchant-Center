<?php
/**
 * REST API
 *
 * Registers and handles all REST endpoints under /wp-json/mescio-for-agents/v1/:
 *   GET /markdown   — single post as Markdown (by id or url)
 *   GET /context    — site metadata + llms.txt content (for MCP servers)
 *   GET /search     — full-text search with Markdown URLs
 *   GET /page       — single post/page by id or slug
 *   GET /openapi    — OpenAPI 3.1 schema for this API
 *
 * @package Mescio_For_Agents
 */

defined( 'ABSPATH' ) || exit;

class Mescio_For_Agents_Rest {

    const NAMESPACE = 'mescio-for-agents/v1';

    // ── Registration ──────────────────────────────────────────────────────────

    public static function register_routes(): void {
        register_rest_route( self::NAMESPACE, '/markdown', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'markdown_callback' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'url' => [ 'required' => false, 'sanitize_callback' => 'esc_url_raw' ],
                'id'  => [ 'required' => false, 'sanitize_callback' => 'absint' ],
            ],
        ] );

        register_rest_route( self::NAMESPACE, '/context', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'context_callback' ],
            'permission_callback' => '__return_true',
        ] );

        register_rest_route( self::NAMESPACE, '/search', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'search_callback' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'q'        => [ 'required' => true,  'sanitize_callback' => 'sanitize_text_field' ],
                'type'     => [ 'required' => false, 'sanitize_callback' => 'sanitize_key' ],
                'per_page' => [ 'required' => false, 'sanitize_callback' => 'absint', 'default' => 5 ],
            ],
        ] );

        register_rest_route( self::NAMESPACE, '/page', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'page_callback' ],
            'permission_callback' => '__return_true',
            'args'                => [
                'slug' => [ 'required' => false, 'sanitize_callback' => 'sanitize_title' ],
                'id'   => [ 'required' => false, 'sanitize_callback' => 'absint' ],
            ],
        ] );

        register_rest_route( self::NAMESPACE, '/openapi', [
            'methods'             => 'GET',
            'callback'            => [ __CLASS__, 'openapi_callback' ],
            'permission_callback' => '__return_true',
        ] );
    }

    // ── Callbacks ─────────────────────────────────────────────────────────────

    /**
     * GET /markdown — return a single post as a Markdown plain-text response.
     */
    public static function markdown_callback( WP_REST_Request $request ): WP_REST_Response|WP_Error {
        $post = self::resolve_post( $request );

        if ( is_wp_error( $post ) ) {
            return $post;
        }

        if ( ! self::can_read( $post ) ) {
            return new WP_Error( 'forbidden', 'You do not have permission to read this post.', [ 'status' => 403 ] );
        }

        if ( ! self::post_type_enabled( $post ) ) {
            return new WP_Error( 'post_type_disabled', 'This post type is not enabled for Markdown output.', [ 'status' => 403 ] );
        }

        $markdown = Mescio_For_Agents_Markdown::post_to_markdown( $post );
        $tokens   = Mescio_For_Agents_Markdown::estimate_tokens( $markdown );
        $lang     = Mescio_For_Agents_I18n::detect_post_language( $post );

        $response = new WP_REST_Response( null, 200 );
        $response->set_headers( [
            'Content-Type'      => 'text/markdown; charset=utf-8',
            'Content-Language'  => $lang,
            'Vary'              => 'Accept',
            'X-Markdown-Tokens' => (string) $tokens,
            'Content-Signal'    => Mescio_For_Agents_Content_Signals::to_string(),
        ] );

        // RFC 8288 Link headers for agent discovery
        foreach ( Mescio_For_Agents_Link_Headers::build_links( get_permalink( $post->ID ) ) as $link ) {
            $rel   = $link['rel'];
            $value = '<' . esc_url_raw( $link['url'] ) . '>; rel="' . esc_attr( $rel ) . '"'
                   . ( ! empty( $link['type'] ) ? '; type="' . esc_attr( $link['type'] ) . '"' : '' );
            $response->header( 'Link', $value, false );
        }

        add_filter( 'rest_pre_serve_request', static function ( $served ) use ( $markdown ) {
            if ( ! $served ) {
                // Output raw Markdown — plain text, not HTML. wp_check_invalid_utf8() ensures clean UTF-8.
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown is plain text, not HTML
                echo wp_check_invalid_utf8( $markdown );
                return true;
            }
            return $served;
        } );

        return $response;
    }

    /**
     * GET /context — site metadata + llms.txt content for MCP servers.
     */
    public static function context_callback( WP_REST_Request $request ): WP_REST_Response {
        $llms = Mescio_For_Agents_Llms::build_index();
        return new WP_REST_Response( [
            'site'            => get_bloginfo( 'name' ),
            'site_url'        => home_url( '/' ),
            'plugin'          => 'mescio-for-agents',
            'version'         => Mescio_For_Agents::VERSION,
            'generated_at'    => gmdate( 'c' ),
            'source_url'      => home_url( '/llms.txt' ),
            'full_source_url' => home_url( '/llms-full.txt' ),
            'markdown_tokens' => Mescio_For_Agents_Markdown::estimate_tokens( $llms ),
            'content'         => $llms,
        ], 200 );
    }

    /**
     * GET /search — full-text search returning result summaries with Markdown URLs.
     * Token count is estimated from raw content to avoid running the full
     * Markdown converter on every result (which would be very expensive).
     */
    public static function search_callback( WP_REST_Request $request ): WP_REST_Response {
        $query    = sanitize_text_field( (string) $request->get_param( 'q' ) );
        $type     = sanitize_key( (string) $request->get_param( 'type' ) );
        $per_page = max( 1, min( 20, (int) $request->get_param( 'per_page' ) ) );

        $enabled_types = apply_filters(
            'mescio_enabled_post_types',
            (array) get_option( 'mescio_post_types', Mescio_For_Agents::DEFAULT_POST_TYPES )
        );

        if ( $type && ! in_array( $type, $enabled_types, true ) ) {
            return new WP_REST_Response( [ 'query' => $query, 'results' => [] ], 200 );
        }

        $posts = get_posts( [
            's'              => $query,
            'post_type'      => $type ?: $enabled_types,
            'post_status'    => 'publish',
            'posts_per_page' => $per_page,
            'orderby'        => 'relevance',
            'order'          => 'DESC',
        ] );

        $results = array_map( static function ( WP_Post $post ): array {
            $estimated_tokens = Mescio_For_Agents_Markdown::estimate_tokens(
                wp_strip_all_tags( $post->post_content )
            );
            return [
                'id'                => $post->ID,
                'title'             => get_the_title( $post ),
                'slug'              => $post->post_name,
                'url'               => get_permalink( $post ),
                'type'              => $post->post_type,
                'description'       => Mescio_For_Agents_Markdown::get_excerpt( $post ),
                'markdown_url'      => rest_url( 'mescio-for-agents/v1/markdown?id=' . $post->ID ),
                'estimated_tokens'  => $estimated_tokens,
                'last_modified_gmt' => get_post_modified_time( 'c', true, $post ),
            ];
        }, $posts );

        return new WP_REST_Response( [ 'query' => $query, 'results' => $results ], 200 );
    }

    /**
     * GET /page — return a single post/page as a JSON object including full Markdown.
     */
    public static function page_callback( WP_REST_Request $request ): WP_REST_Response|WP_Error {
        $post = null;

        if ( $request->get_param( 'id' ) ) {
            $post = get_post( (int) $request->get_param( 'id' ) );
        } elseif ( $request->get_param( 'slug' ) ) {
            $slug          = sanitize_title( (string) $request->get_param( 'slug' ) );
            $enabled_types = (array) get_option( 'mescio_post_types', Mescio_For_Agents::DEFAULT_POST_TYPES );
            foreach ( $enabled_types as $post_type ) {
                $candidate = get_page_by_path( $slug, OBJECT, $post_type );
                if ( $candidate instanceof WP_Post ) {
                    $post = $candidate;
                    break;
                }
            }
        }

        if ( ! $post instanceof WP_Post || 'publish' !== $post->post_status ) {
            return new WP_Error( 'not_found', 'Post not found.', [ 'status' => 404 ] );
        }

        $markdown = Mescio_For_Agents_Markdown::post_to_markdown( $post );

        return new WP_REST_Response( [
            'id'              => $post->ID,
            'title'           => get_the_title( $post ),
            'slug'            => $post->post_name,
            'type'            => $post->post_type,
            'url'             => get_permalink( $post ),
            'description'     => Mescio_For_Agents_Markdown::get_excerpt( $post ),
            'markdown'        => $markdown,
            'markdown_tokens' => Mescio_For_Agents_Markdown::estimate_tokens( $markdown ),
            'language'        => Mescio_For_Agents_I18n::detect_post_language( $post ),
        ], 200 );
    }

    /**
     * GET /openapi — OpenAPI 3.1 schema for this plugin's REST API.
     */
    public static function openapi_callback( WP_REST_Request $request ): WP_REST_Response {
        $response = new WP_REST_Response( self::build_openapi_schema(), 200 );
        $response->set_headers( [ 'Content-Type' => 'application/json; charset=utf-8' ] );
        return $response;
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    /**
     * Resolve a WP_Post from a REST request that accepts either `id` or `url`.
     *
     * @return WP_Post|WP_Error
     */
    private static function resolve_post( WP_REST_Request $request ) {
        if ( $request->get_param( 'id' ) ) {
            $post = get_post( (int) $request->get_param( 'id' ) );
        } elseif ( $request->get_param( 'url' ) ) {
            $post_id = url_to_postid( $request->get_param( 'url' ) );
            $post    = $post_id ? get_post( $post_id ) : null;
        } else {
            return new WP_Error( 'missing_param', 'Provide either id or url.', [ 'status' => 400 ] );
        }

        if ( ! $post instanceof WP_Post ) {
            return new WP_Error( 'not_found', 'Post not found.', [ 'status' => 404 ] );
        }
        return $post;
    }

    /**
     * Return true if the given post can be read by the current user.
     * Published posts are always readable; other statuses require capability.
     */
    private static function can_read( WP_Post $post ): bool {
        if ( $post->post_status === 'publish' ) {
            return true;
        }
        return current_user_can( 'read_post', $post->ID );
    }

    /**
     * Return true if the post's type is enabled in plugin settings.
     */
    private static function post_type_enabled( WP_Post $post ): bool {
        $enabled = apply_filters(
            'mescio_enabled_post_types',
            (array) get_option( 'mescio_post_types', Mescio_For_Agents::DEFAULT_POST_TYPES )
        );
        return in_array( $post->post_type, $enabled, true );
    }

    /**
     * Build the OpenAPI 3.1 schema array.
     */
    private static function build_openapi_schema(): array {
        return [
            'openapi' => '3.1.0',
            'info'    => [
                'title'       => get_bloginfo( 'name' ) . ' Agents API',
                'version'     => Mescio_For_Agents::VERSION,
                'description' => 'Read-only API for llms.txt, Markdown content, and site search.',
            ],
            'servers' => [
                [ 'url' => home_url( '/' ) ],
            ],
            'paths'   => [
                '/wp-json/mescio-for-agents/v1/context' => [
                    'get' => [
                        'operationId' => 'getSiteContext',
                        'summary'     => 'Retrieve llms.txt context and metadata.',
                        'responses'   => [
                            '200' => [
                                'description' => 'Site context.',
                                'content'     => [
                                    'application/json' => [
                                        'schema' => [
                                            'type'       => 'object',
                                            'properties' => [
                                                'site'            => [ 'type' => 'string' ],
                                                'site_url'        => [ 'type' => 'string' ],
                                                'plugin'          => [ 'type' => 'string' ],
                                                'version'         => [ 'type' => 'string' ],
                                                'generated_at'    => [ 'type' => 'string' ],
                                                'source_url'      => [ 'type' => 'string' ],
                                                'full_source_url' => [ 'type' => 'string' ],
                                                'markdown_tokens' => [ 'type' => 'integer' ],
                                                'content'         => [ 'type' => 'string' ],
                                            ],
                                            'required' => [ 'site', 'content' ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                '/wp-json/mescio-for-agents/v1/search' => [
                    'get' => [
                        'operationId' => 'searchSiteContent',
                        'summary'     => 'Search published content.',
                        'parameters'  => [
                            [ 'in' => 'query', 'name' => 'q',        'required' => true,  'schema' => [ 'type' => 'string' ],  'description' => 'Search query' ],
                            [ 'in' => 'query', 'name' => 'type',     'required' => false, 'schema' => [ 'type' => 'string' ],  'description' => 'Optional post type filter' ],
                            [ 'in' => 'query', 'name' => 'per_page', 'required' => false, 'schema' => [ 'type' => 'integer', 'default' => 5 ] ],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'Search results',
                                'content'     => [
                                    'application/json' => [
                                        'schema' => [
                                            'type'       => 'object',
                                            'properties' => [
                                                'query'   => [ 'type' => 'string' ],
                                                'results' => [
                                                    'type'  => 'array',
                                                    'items' => [
                                                        'type'       => 'object',
                                                        'properties' => [
                                                            'id'               => [ 'type' => 'integer' ],
                                                            'title'            => [ 'type' => 'string' ],
                                                            'slug'             => [ 'type' => 'string' ],
                                                            'url'              => [ 'type' => 'string' ],
                                                            'type'             => [ 'type' => 'string' ],
                                                            'description'      => [ 'type' => 'string' ],
                                                            'markdown_url'     => [ 'type' => 'string' ],
                                                            'estimated_tokens' => [ 'type' => 'integer' ],
                                                        ],
                                                    ],
                                                ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
                '/wp-json/mescio-for-agents/v1/page' => [
                    'get' => [
                        'operationId' => 'getPageMarkdown',
                        'summary'     => 'Get a single page or post as Markdown.',
                        'parameters'  => [
                            [ 'in' => 'query', 'name' => 'id',   'required' => false, 'schema' => [ 'type' => 'integer' ] ],
                            [ 'in' => 'query', 'name' => 'slug', 'required' => false, 'schema' => [ 'type' => 'string' ] ],
                        ],
                        'responses' => [
                            '200' => [
                                'description' => 'Single page as Markdown',
                                'content'     => [
                                    'application/json' => [
                                        'schema' => [
                                            'type'       => 'object',
                                            'properties' => [
                                                'id'              => [ 'type' => 'integer' ],
                                                'title'           => [ 'type' => 'string' ],
                                                'slug'            => [ 'type' => 'string' ],
                                                'type'            => [ 'type' => 'string' ],
                                                'url'             => [ 'type' => 'string' ],
                                                'description'     => [ 'type' => 'string' ],
                                                'markdown'        => [ 'type' => 'string' ],
                                                'markdown_tokens' => [ 'type' => 'integer' ],
                                                'language'        => [ 'type' => 'string' ],
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
