<?php
/**
 * SEO Module — Replaces Yoast SEO basics.
 *
 * Features:
 * - Meta title/description per post/page (meta box)
 * - OpenGraph tags (og:title, og:description, og:image)
 * - Twitter Card tags
 * - Canonical URL
 * - Robots meta per page (noindex/nofollow)
 * - XML Sitemap generation
 * - Focus keyword analysis
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AIREWP_SEO {

    private const META_KEY_TITLE       = '_airewp_seo_title';
    private const META_KEY_DESC        = '_airewp_seo_desc';
    private const META_KEY_KEYWORD     = '_airewp_seo_keyword';
    private const META_KEY_NOINDEX     = '_airewp_seo_noindex';
    private const META_KEY_NOFOLLOW    = '_airewp_seo_nofollow';
    private const META_KEY_CANONICAL   = '_airewp_seo_canonical';
    private const SITEMAP_OPTION       = 'airewp_sitemap_last_generated';

    public function __construct() {
        $settings = AI_Ready_WP::get_settings();
        if ( empty( $settings['enable_seo'] ) ) {
            return;
        }

        // Meta box on posts/pages
        add_action( 'add_meta_boxes', [ $this, 'add_meta_box' ] );
        add_action( 'save_post', [ $this, 'save_meta_box' ], 10, 2 );

        // Output meta tags in <head>
        add_action( 'wp_head', [ $this, 'output_meta_tags' ], 1 );

        // Remove default WP title if we provide one
        add_filter( 'pre_get_document_title', [ $this, 'filter_title' ], 99 );

        // XML Sitemap
        add_action( 'init', [ $this, 'register_sitemap_route' ] );
        add_action( 'save_post', [ $this, 'invalidate_sitemap' ] );
        add_action( 'delete_post', [ $this, 'invalidate_sitemap' ] );
    }

    // ─── Meta Box ───────────────────────────────────────────

    public function add_meta_box(): void {
        $post_types = get_post_types( [ 'public' => true ] );
        foreach ( $post_types as $pt ) {
            add_meta_box(
                'airewp_seo',
                __( 'SEO Settings', 'ai-ready-wp' ),
                [ $this, 'render_meta_box' ],
                $pt,
                'normal',
                'high'
            );
        }
    }

    public function render_meta_box( \WP_Post $post ): void {
        wp_nonce_field( 'airewp_seo_save', 'airewp_seo_nonce' );

        $title     = get_post_meta( $post->ID, self::META_KEY_TITLE, true );
        $desc      = get_post_meta( $post->ID, self::META_KEY_DESC, true );
        $keyword   = get_post_meta( $post->ID, self::META_KEY_KEYWORD, true );
        $noindex   = get_post_meta( $post->ID, self::META_KEY_NOINDEX, true );
        $nofollow  = get_post_meta( $post->ID, self::META_KEY_NOFOLLOW, true );
        $canonical = get_post_meta( $post->ID, self::META_KEY_CANONICAL, true );

        ?>
        <div class="airewp-seo-box" style="display:grid;gap:12px;">
            <div>
                <label for="airewp_seo_title"><strong><?php esc_html_e( 'SEO Title', 'ai-ready-wp' ); ?></strong></label>
                <input type="text" id="airewp_seo_title" name="airewp_seo_title"
                       value="<?php echo esc_attr( $title ); ?>" class="widefat"
                       placeholder="<?php echo esc_attr( $post->post_title ); ?>" />
                <p class="description">
                    <?php
                    $len = mb_strlen( $title ?: $post->post_title );
                    $color = $len > 60 ? '#d63638' : ( $len > 50 ? '#dba617' : '#00a32a' );
                    printf(
                        '<span style="color:%s">%d/60</span> %s',
                        esc_attr( $color ),
                        absint( $len ),
                        esc_html__( 'characters. Recommended: 50-60.', 'ai-ready-wp' )
                    );
                    ?>
                </p>
            </div>
            <div>
                <label for="airewp_seo_desc"><strong><?php esc_html_e( 'Meta Description', 'ai-ready-wp' ); ?></strong></label>
                <textarea id="airewp_seo_desc" name="airewp_seo_desc" class="widefat" rows="3"
                          placeholder="<?php esc_attr_e( 'Auto-generated from content if empty.', 'ai-ready-wp' ); ?>"><?php echo esc_textarea( $desc ); ?></textarea>
                <p class="description">
                    <?php
                    $dlen = mb_strlen( $desc );
                    $dcolor = $dlen > 160 ? '#d63638' : ( $dlen > 120 ? '#dba617' : '#00a32a' );
                    printf(
                        '<span style="color:%s">%d/160</span> %s',
                        esc_attr( $dcolor ),
                        absint( $dlen ),
                        esc_html__( 'characters. Recommended: 120-160.', 'ai-ready-wp' )
                    );
                    ?>
                </p>
            </div>
            <div>
                <label for="airewp_seo_keyword"><strong><?php esc_html_e( 'Focus Keyword', 'ai-ready-wp' ); ?></strong></label>
                <input type="text" id="airewp_seo_keyword" name="airewp_seo_keyword"
                       value="<?php echo esc_attr( $keyword ); ?>" class="widefat"
                       placeholder="<?php esc_attr_e( 'e.g.: web design agency', 'ai-ready-wp' ); ?>" />
                <?php if ( $keyword && $post->post_content ) : ?>
                    <?php $analysis = self::analyze_keyword( $keyword, $post ); ?>
                    <div class="airewp-keyword-analysis" style="margin-top:8px;padding:8px;background:#f9f9f9;border-radius:4px;">
                        <?php foreach ( $analysis as $check ) : ?>
                            <div style="margin:2px 0;">
                                <?php
                            echo wp_kses(
                                $check['pass']
                                    ? '<span style="color:#00a32a">&#10003;</span>'
                                    : '<span style="color:#d63638">&#10007;</span>',
                                [ 'span' => [ 'style' => [] ] ]
                            );
                            ?>
                                <?php echo esc_html( $check['label'] ); ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
            <div>
                <label for="airewp_seo_canonical"><strong><?php esc_html_e( 'Canonical URL', 'ai-ready-wp' ); ?></strong></label>
                <input type="url" id="airewp_seo_canonical" name="airewp_seo_canonical"
                       value="<?php echo esc_attr( $canonical ); ?>" class="widefat"
                       placeholder="<?php esc_attr_e( 'Leave empty to use default permalink.', 'ai-ready-wp' ); ?>" />
            </div>
            <div style="display:flex;gap:24px;">
                <label>
                    <input type="checkbox" name="airewp_seo_noindex" value="1" <?php checked( $noindex, '1' ); ?> />
                    <?php esc_html_e( 'noindex (hide from search engines)', 'ai-ready-wp' ); ?>
                </label>
                <label>
                    <input type="checkbox" name="airewp_seo_nofollow" value="1" <?php checked( $nofollow, '1' ); ?> />
                    <?php esc_html_e( 'nofollow (don\'t follow links)', 'ai-ready-wp' ); ?>
                </label>
            </div>
        </div>
        <?php
    }

    public function save_meta_box( int $post_id, \WP_Post $post ): void {
        if ( ! isset( $_POST['airewp_seo_nonce'] ) ) {
            return;
        }
        if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['airewp_seo_nonce'] ) ), 'airewp_seo_save' ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return;
        }

        $fields = [
            self::META_KEY_TITLE     => 'airewp_seo_title',
            self::META_KEY_DESC      => 'airewp_seo_desc',
            self::META_KEY_KEYWORD   => 'airewp_seo_keyword',
            self::META_KEY_CANONICAL => 'airewp_seo_canonical',
        ];

        foreach ( $fields as $meta_key => $input_key ) {
            $value = isset( $_POST[ $input_key ] )
                ? sanitize_text_field( wp_unslash( $_POST[ $input_key ] ) )
                : '';
            if ( $meta_key === self::META_KEY_CANONICAL && $value ) {
                $value = esc_url_raw( $value );
            }
            update_post_meta( $post_id, $meta_key, $value );
        }

        // Checkboxes
        update_post_meta( $post_id, self::META_KEY_NOINDEX, ! empty( $_POST['airewp_seo_noindex'] ) ? '1' : '' );
        update_post_meta( $post_id, self::META_KEY_NOFOLLOW, ! empty( $_POST['airewp_seo_nofollow'] ) ? '1' : '' );
    }

    // ─── Meta Tags Output ───────────────────────────────────

    public function output_meta_tags(): void {
        if ( is_admin() ) {
            return;
        }

        $post = get_queried_object();
        if ( ! $post instanceof \WP_Post ) {
            $this->output_home_meta();
            return;
        }

        $title     = get_post_meta( $post->ID, self::META_KEY_TITLE, true ) ?: $post->post_title;
        $desc      = get_post_meta( $post->ID, self::META_KEY_DESC, true )
                     ?: wp_trim_words( wp_strip_all_tags( $post->post_content ), 25, '...' );
        $canonical = get_post_meta( $post->ID, self::META_KEY_CANONICAL, true ) ?: get_permalink( $post->ID );
        $noindex   = get_post_meta( $post->ID, self::META_KEY_NOINDEX, true );
        $nofollow  = get_post_meta( $post->ID, self::META_KEY_NOFOLLOW, true );

        // Get OG image
        $image = get_the_post_thumbnail_url( $post->ID, 'large' );
        if ( ! $image ) {
            $settings = AI_Ready_WP::get_settings();
            $image = $settings['company_logo'] ?? '';
        }

        // Meta description
        if ( $desc ) {
            printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $desc ) );
        }

        // Canonical
        printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $canonical ) );

        // Robots
        $robots = [];
        if ( $noindex ) {
            $robots[] = 'noindex';
        }
        if ( $nofollow ) {
            $robots[] = 'nofollow';
        }
        if ( $robots ) {
            printf( '<meta name="robots" content="%s" />' . "\n", esc_attr( implode( ', ', $robots ) ) );
        }

        // OpenGraph
        echo '<meta property="og:type" content="article" />' . "\n";
        printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $title ) );
        if ( $desc ) {
            printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $desc ) );
        }
        printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( $canonical ) );
        if ( $image ) {
            printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $image ) );
        }
        printf( '<meta property="og:site_name" content="%s" />' . "\n", esc_attr( get_bloginfo( 'name' ) ) );

        // Twitter Card
        echo '<meta name="twitter:card" content="summary_large_image" />' . "\n";
        printf( '<meta name="twitter:title" content="%s" />' . "\n", esc_attr( $title ) );
        if ( $desc ) {
            printf( '<meta name="twitter:description" content="%s" />' . "\n", esc_attr( $desc ) );
        }
        if ( $image ) {
            printf( '<meta name="twitter:image" content="%s" />' . "\n", esc_url( $image ) );
        }
    }

    private function output_home_meta(): void {
        if ( ! is_front_page() && ! is_home() ) {
            return;
        }

        $settings = AI_Ready_WP::get_settings();
        $title    = $settings['company_name'] ?? get_bloginfo( 'name' );
        $desc     = $settings['company_desc'] ?? get_bloginfo( 'description' );
        $url      = home_url( '/' );
        $image    = $settings['company_logo'] ?? '';

        if ( $desc ) {
            printf( '<meta name="description" content="%s" />' . "\n", esc_attr( $desc ) );
        }
        printf( '<link rel="canonical" href="%s" />' . "\n", esc_url( $url ) );
        echo '<meta property="og:type" content="website" />' . "\n";
        printf( '<meta property="og:title" content="%s" />' . "\n", esc_attr( $title ) );
        if ( $desc ) {
            printf( '<meta property="og:description" content="%s" />' . "\n", esc_attr( $desc ) );
        }
        printf( '<meta property="og:url" content="%s" />' . "\n", esc_url( $url ) );
        if ( $image ) {
            printf( '<meta property="og:image" content="%s" />' . "\n", esc_url( $image ) );
        }
    }

    public function filter_title( string $title ): string {
        if ( is_admin() || ! is_singular() ) {
            return $title;
        }

        $post = get_queried_object();
        if ( ! $post instanceof \WP_Post ) {
            return $title;
        }

        $custom = get_post_meta( $post->ID, self::META_KEY_TITLE, true );
        if ( $custom ) {
            return $custom . ' — ' . get_bloginfo( 'name' );
        }

        return $title;
    }

    // ─── XML Sitemap ──────────────────────────────────

    public function register_sitemap_route(): void {
        add_rewrite_rule( '^sitemap\.xml$', 'index.php?airewp_sitemap=1', 'top' );
        add_filter( 'query_vars', function ( array $vars ): array {
            $vars[] = 'airewp_sitemap';
            return $vars;
        } );
        add_action( 'template_redirect', [ $this, 'serve_sitemap' ] );
    }

    public function serve_sitemap(): void {
        if ( ! get_query_var( 'airewp_sitemap' ) ) {
            return;
        }

        header( 'Content-Type: application/xml; charset=utf-8' );
        header( 'X-Robots-Tag: noindex' );

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        // Homepage
        printf(
            "  <url>\n    <loc>%s</loc>\n    <changefreq>daily</changefreq>\n    <priority>1.0</priority>\n  </url>\n",
            esc_url( home_url( '/' ) )
        );

        // Pages
        $pages = get_posts( [
            'post_type'      => 'page',
            'post_status'    => 'publish',
            'posts_per_page' => 500,
            'meta_query'     => [
                'relation' => 'OR',
                [
                    'key'     => self::META_KEY_NOINDEX,
                    'compare' => 'NOT EXISTS',
                ],
                [
                    'key'     => self::META_KEY_NOINDEX,
                    'value'   => '1',
                    'compare' => '!=',
                ],
            ],
        ] );

        foreach ( $pages as $page ) {
            printf(
                "  <url>\n    <loc>%s</loc>\n    <lastmod>%s</lastmod>\n    <changefreq>weekly</changefreq>\n    <priority>0.8</priority>\n  </url>\n",
                esc_url( get_permalink( $page->ID ) ),
                esc_html( get_the_modified_date( 'c', $page ) )
            );
        }

        // Posts
        $posts = get_posts( [
            'post_type'      => 'post',
            'post_status'    => 'publish',
            'posts_per_page' => 1000,
            'meta_query'     => [
                'relation' => 'OR',
                [
                    'key'     => self::META_KEY_NOINDEX,
                    'compare' => 'NOT EXISTS',
                ],
                [
                    'key'     => self::META_KEY_NOINDEX,
                    'value'   => '1',
                    'compare' => '!=',
                ],
            ],
        ] );

        foreach ( $posts as $p ) {
            printf(
                "  <url>\n    <loc>%s</loc>\n    <lastmod>%s</lastmod>\n    <changefreq>monthly</changefreq>\n    <priority>0.6</priority>\n  </url>\n",
                esc_url( get_permalink( $p->ID ) ),
                esc_html( get_the_modified_date( 'c', $p ) )
            );
        }

        echo '</urlset>' . "\n";
        exit;
    }

    public function invalidate_sitemap(): void {
        delete_option( self::SITEMAP_OPTION );
    }

    // ─── Focus Keyword Analysis ───────────────────────

    /**
     * Analyze focus keyword placement.
     *
     * @return array<array{label: string, pass: bool}>
     */
    public static function analyze_keyword( string $keyword, \WP_Post $post ): array {
        $kw_lower    = mb_strtolower( $keyword );
        $title       = mb_strtolower( $post->post_title );
        $content     = mb_strtolower( wp_strip_all_tags( $post->post_content ) );
        $slug        = $post->post_name;
        $meta_desc   = mb_strtolower( get_post_meta( $post->ID, self::META_KEY_DESC, true ) ?: '' );
        $word_count  = str_word_count( $content );
        $kw_count    = mb_substr_count( $content, $kw_lower );
        $density     = $word_count > 0 ? ( $kw_count / $word_count ) * 100 : 0;

        return [
            [
                'label' => __( 'Keyword in title', 'ai-ready-wp' ),
                'pass'  => str_contains( $title, $kw_lower ),
            ],
            [
                'label' => __( 'Keyword in URL slug', 'ai-ready-wp' ),
                'pass'  => str_contains( $slug, sanitize_title( $keyword ) ),
            ],
            [
                'label' => __( 'Keyword in meta description', 'ai-ready-wp' ),
                'pass'  => $meta_desc && str_contains( $meta_desc, $kw_lower ),
            ],
            [
                'label' => sprintf(
                    /* translators: %s: density percentage */
                    __( 'Keyword density: %s%% (aim for 1-3%%)', 'ai-ready-wp' ),
                    number_format( $density, 1 )
                ),
                'pass'  => $density >= 0.5 && $density <= 4.0,
            ],
            [
                'label' => sprintf(
                    /* translators: %d: word count */
                    __( 'Content length: %d words (min 300)', 'ai-ready-wp' ),
                    $word_count
                ),
                'pass'  => $word_count >= 300,
            ],
            [
                'label' => __( 'Keyword in first paragraph', 'ai-ready-wp' ),
                'pass'  => self::keyword_in_first_paragraph( $kw_lower, $content ),
            ],
        ];
    }

    private static function keyword_in_first_paragraph( string $kw, string $content ): bool {
        $first = mb_substr( $content, 0, 500 );
        return str_contains( $first, $kw );
    }
}
