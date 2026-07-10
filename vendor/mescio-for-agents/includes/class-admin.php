<?php
/**
 * Admin Settings
 *
 * WordPress admin UI: settings page, settings fields, metabox registration
 * and save, settings sanitization callbacks.
 *
 * @package Mescio_For_Agents
 */

defined( 'ABSPATH' ) || exit;

class Mescio_For_Agents_Admin {

    // ── Menu & settings registration ──────────────────────────────────────────

    public static function register_menu(): void {
        add_options_page(
            'Mescio for Agents',
            'Mescio for Agents',
            'manage_options',
            'mescio-for-agents',
            [ __CLASS__, 'settings_page' ]
        );
    }

    public static function register_settings(): void {
        register_setting( 'mescio_settings', 'mescio_post_types', [
            'type'              => 'array',
            'sanitize_callback' => [ __CLASS__, 'sanitize_post_types' ],
            'default'           => Mescio_For_Agents::DEFAULT_POST_TYPES,
        ] );
        register_setting( 'mescio_settings', 'mescio_primary_lang', [
            'type'              => 'string',
            'sanitize_callback' => 'sanitize_key',
            'default'           => '',
        ] );
        register_setting( 'mescio_settings', 'mescio_extra_langs', [
            'type'              => 'array',
            'sanitize_callback' => [ __CLASS__, 'sanitize_lang_list' ],
            'default'           => [],
        ] );
        register_setting( 'mescio_settings', 'mescio_agents_txt_directives', [
            'type'              => 'string',
            'sanitize_callback' => [ 'Mescio_For_Agents_Agents_Txt', 'sanitize_directives' ],
            'default'           => '',
        ] );
        Mescio_For_Agents_Content_Signals::register_settings();

        add_settings_section( 'mescio_section_content',    '📄 ' . __( 'Content', 'mescio-for-agents' ),    '__return_false', 'mescio-for-agents' );
        add_settings_section( 'mescio_section_language',   '🌍 ' . __( 'Language', 'mescio-for-agents' ),   '__return_false', 'mescio-for-agents' );
        add_settings_section( 'mescio_section_agents_txt', '🤖 ' . __( 'agents.txt', 'mescio-for-agents' ), '__return_false', 'mescio-for-agents' );

        add_settings_field( 'mescio_post_types',           __( 'Post types', 'mescio-for-agents' ),           [ __CLASS__, 'field_post_types' ],           'mescio-for-agents', 'mescio_section_content' );
        add_settings_field( 'mescio_primary_lang',         __( 'Primary language', 'mescio-for-agents' ),     [ __CLASS__, 'field_primary_lang' ],         'mescio-for-agents', 'mescio_section_language' );
        add_settings_field( 'mescio_extra_langs',          __( 'Additional languages', 'mescio-for-agents' ), [ __CLASS__, 'field_extra_langs' ],          'mescio-for-agents', 'mescio_section_language' );
        add_settings_field( 'mescio_agents_txt_directives', __( 'Directives', 'mescio-for-agents' ),          [ __CLASS__, 'field_agents_txt' ],           'mescio-for-agents', 'mescio_section_agents_txt' );
    }

    // ── Sanitize callbacks ────────────────────────────────────────────────────

    /**
     * Sanitize an array of post type slugs.
     *
     * @param mixed $value
     * @return array<string>
     */
    public static function sanitize_post_types( $value ): array {
        if ( ! is_array( $value ) ) {
            return [];
        }
        return array_values(
            array_filter(
                array_map( 'sanitize_key', $value ),
                static fn( $v ) => $v !== ''
            )
        );
    }

    /**
     * Sanitize an array of BCP-47 language codes.
     * Only codes present in SUPPORTED_LANGUAGES are kept.
     *
     * @param mixed $value
     * @return array<string>
     */
    public static function sanitize_lang_list( $value ): array {
        if ( ! is_array( $value ) ) {
            return [];
        }
        $allowed = array_keys( Mescio_For_Agents_I18n::SUPPORTED_LANGUAGES );
        return array_values(
            array_filter(
                array_map( 'sanitize_key', $value ),
                static fn( $v ) => in_array( $v, $allowed, true )
            )
        );
    }

    // ── Settings fields ───────────────────────────────────────────────────────

    public static function field_post_types(): void {
        $enabled    = (array) get_option( 'mescio_post_types', Mescio_For_Agents::DEFAULT_POST_TYPES );
        $post_types = get_post_types( [ 'public' => true ], 'objects' );
        echo '<div style="display:flex;flex-wrap:wrap;gap:8px 24px;margin-top:4px">';
        foreach ( $post_types as $pt ) {
            printf(
                '<label style="display:flex;align-items:center;gap:6px;cursor:pointer">'
                . '<input type="checkbox" name="mescio_post_types[]" value="%s" %s>'
                . '<span>%s</span><code style="background:#f0f0f0;padding:1px 5px;border-radius:3px;font-size:11px">%s</code>'
                . '</label>',
                esc_attr( $pt->name ),
                checked( in_array( $pt->name, $enabled, true ), true, false ),
                esc_html( $pt->label ),
                esc_html( $pt->name )
            );
        }
        echo '</div>';
    }

    public static function field_primary_lang(): void {
        $saved    = get_option( 'mescio_primary_lang', '' );
        $detected = Mescio_For_Agents_I18n::detect_site_language();
        $langs    = Mescio_For_Agents_I18n::SUPPORTED_LANGUAGES;
        echo '<select name="mescio_primary_lang" style="min-width:220px">';
        printf(
            '<option value="">— ' . esc_html__( 'Auto-detect', 'mescio-for-agents' ) . ' (%s %s) —</option>',
            esc_html( $langs[ $detected ][0] ?? '' ),
            esc_html( $langs[ $detected ][1] ?? $detected )
        );
        foreach ( $langs as $code => [ $flag, $native, $english ] ) {
            printf(
                '<option value="%s" %s>%s %s (%s)</option>',
                esc_attr( $code ), selected( $saved, $code, false ),
                esc_html( $flag ), esc_html( $native ), esc_html( $english )
            );
        }
        echo '</select>';
        echo '<p class="description" style="margin-top:6px">' . esc_html__( 'Overrides auto-detection. Used in the lang: front matter field and Content-Language header.', 'mescio-for-agents' ) . '</p>';
    }

    public static function field_extra_langs(): void {
        $enabled = (array) get_option( 'mescio_extra_langs', [] );
        $primary = get_option( 'mescio_primary_lang', '' ) ?: Mescio_For_Agents_I18n::detect_site_language();
        $langs   = Mescio_For_Agents_I18n::SUPPORTED_LANGUAGES;

        $plugin_active = function_exists( 'icl_get_languages' ) ? 'WPML'
            : ( function_exists( 'pll_languages_list' ) ? 'Polylang' : null );
        if ( $plugin_active ) {
            echo '<p class="description" style="color:#2271b1">&#x2705; <strong>' . esc_html( $plugin_active ) . '</strong> ' . esc_html__( 'detected — translations are managed automatically.', 'mescio-for-agents' ) . '</p>';
        }

        echo '<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:8px;margin-top:8px;padding:16px;background:#f9f9f9;border:1px solid #ddd;border-radius:6px">';
        foreach ( $langs as $code => [ $flag, $native, $english ] ) {
            if ( $code === $primary ) {
                continue;
            }
            $is_checked = in_array( $code, $enabled, true );
            printf(
                '<label style="display:flex;align-items:center;gap:8px;cursor:pointer;padding:4px 6px;border-radius:4px;%s">'
                . '<input type="checkbox" name="mescio_extra_langs[]" value="%s" %s>'
                . '<span style="font-size:18px">%s</span>'
                . '<span><strong>%s</strong><br><small style="color:#666">%s</small></span>'
                . '</label>',
                $is_checked ? 'background:#e8f0fe' : '',
                esc_attr( $code ),
                checked( $is_checked, true, false ),
                esc_html( $flag ), esc_html( $native ), esc_html( $english )
            );
        }
        echo '</div>';
        echo '<p class="description" style="margin-top:8px">' . esc_html__( 'Added to the translations: front matter and Link: rel=alternate headers.', 'mescio-for-agents' ) . '</p>';
    }

    // ── agents.txt field ──────────────────────────────────────────────────────

    public static function field_agents_txt(): void {
        $directives  = Mescio_For_Agents_Agents_Txt::get_directives();
        $agents_url  = esc_url( home_url( '/agents.txt' ) );
        $preview     = esc_html( Mescio_For_Agents_Agents_Txt::build() );
        ?>
        <p class="description" style="margin-bottom:12px">
            <?php esc_html_e( 'Controls which paths AI agents are allowed or disallowed to access. The file is served at', 'mescio-for-agents' ); ?>
            <a href="<?php echo $agents_url; ?>" target="_blank"><code>/agents.txt</code></a>.
            <?php esc_html_e( 'The SHA-256 hash is computed automatically.', 'mescio-for-agents' ); ?>
        </p>

        <div id="mescio-agents-rows" style="margin-bottom:12px;max-width:680px">
            <?php foreach ( $directives as $i => $d ) : ?>
            <div class="mescio-agents-row" style="display:flex;gap:8px;margin-bottom:6px;align-items:center">
                <input type="text"
                    name="mescio_agents_row_path[]"
                    value="<?php echo esc_attr( $d['path'] ); ?>"
                    placeholder="/path"
                    style="width:260px;font-family:monospace">
                <select name="mescio_agents_row_action[]" style="width:120px">
                    <option value="ALLOW"    <?php selected( $d['action'], 'ALLOW' ); ?>>ALLOW</option>
                    <option value="DISALLOW" <?php selected( $d['action'], 'DISALLOW' ); ?>>DISALLOW</option>
                </select>
                <input type="text"
                    name="mescio_agents_row_params[]"
                    value="<?php echo esc_attr( $d['params'] ); ?>"
                    placeholder="<?php esc_attr_e( 'params e.g. limit=50', 'mescio-for-agents' ); ?>"
                    style="width:200px;font-family:monospace">
                <button type="button" class="button mescio-remove-row" title="<?php esc_attr_e( 'Remove', 'mescio-for-agents' ); ?>">✕</button>
            </div>
            <?php endforeach; ?>
        </div>

        <input type="hidden" name="mescio_agents_txt_directives" id="mescio-agents-json" value="">

        <button type="button" class="button" id="mescio-add-row">
            + <?php esc_html_e( 'Add directive', 'mescio-for-agents' ); ?>
        </button>

        <details style="margin-top:16px;max-width:680px">
            <summary style="cursor:pointer;color:#2271b1;font-size:13px">
                <?php esc_html_e( 'Preview agents.txt', 'mescio-for-agents' ); ?>
            </summary>
            <pre id="mescio-agents-preview" style="background:#1e1e1e;color:#d4d4d4;padding:14px 18px;border-radius:6px;font-size:12px;line-height:1.6;margin-top:8px;overflow-x:auto;white-space:pre"><?php echo $preview; ?></pre>
        </details>

        <script>
        (function() {
            var container = document.getElementById('mescio-agents-rows');
            var jsonField = document.getElementById('mescio-agents-json');

            function rowTemplate() {
                var row = document.createElement('div');
                row.className = 'mescio-agents-row';
                row.style.cssText = 'display:flex;gap:8px;margin-bottom:6px;align-items:center';
                row.innerHTML =
                    '<input type="text" name="mescio_agents_row_path[]" placeholder="/path" style="width:260px;font-family:monospace">' +
                    '<select name="mescio_agents_row_action[]" style="width:120px">' +
                        '<option value="ALLOW">ALLOW</option>' +
                        '<option value="DISALLOW">DISALLOW</option>' +
                    '</select>' +
                    '<input type="text" name="mescio_agents_row_params[]" placeholder="<?php echo esc_js( __( 'params e.g. limit=50', 'mescio-for-agents' ) ); ?>" style="width:200px;font-family:monospace">' +
                    '<button type="button" class="button mescio-remove-row" title="<?php echo esc_js( __( 'Remove', 'mescio-for-agents' ) ); ?>">✕</button>';
                return row;
            }

            document.getElementById('mescio-add-row').addEventListener('click', function() {
                container.appendChild(rowTemplate());
            });

            container.addEventListener('click', function(e) {
                if (e.target.classList.contains('mescio-remove-row')) {
                    e.target.closest('.mescio-agents-row').remove();
                }
            });

            // Before form submit: serialise rows into the hidden JSON field
            var form = container.closest('form');
            if (form) {
                form.addEventListener('submit', function() {
                    var rows = container.querySelectorAll('.mescio-agents-row');
                    var data = [];
                    rows.forEach(function(row) {
                        var path   = row.querySelector('[name="mescio_agents_row_path[]"]').value.trim();
                        var action = row.querySelector('[name="mescio_agents_row_action[]"]').value;
                        var params = row.querySelector('[name="mescio_agents_row_params[]"]').value.trim();
                        if (path) data.push({ path: path, action: action, params: params });
                    });
                    jsonField.value = JSON.stringify(data);
                });
            }
        })();
        </script>
        <?php
    }

    // ── Metabox ───────────────────────────────────────────────────────────────

    public static function register_metabox(): void {
        $enabled_types = apply_filters(
            'mescio_enabled_post_types',
            (array) get_option( 'mescio_post_types', Mescio_For_Agents::DEFAULT_POST_TYPES )
        );
        foreach ( $enabled_types as $post_type ) {
            add_meta_box(
                'mescio_for_agents',
                '&#x1F916; Mescio for Agents — AI Description',
                [ __CLASS__, 'render_metabox' ],
                $post_type,
                'normal',
                'default'
            );
        }
    }

    public static function render_metabox( WP_Post $post ): void {
        wp_nonce_field( 'mescio_save_meta_' . $post->ID, 'mescio_meta_nonce' );
        $description = get_post_meta( $post->ID, Mescio_For_Agents_Markdown::META_DESCRIPTION, true );
        $content     = get_post_meta( $post->ID, Mescio_For_Agents_Markdown::META_CONTENT, true );
        ?>
        <p style="color:#555;margin-bottom:12px;font-size:13px">
            <?php esc_html_e( 'These fields control what AI agents and GPT crawlers see when they request this page as Markdown. Leave blank to use the automatic extraction from the page content.', 'mescio-for-agents' ); ?>
        </p>

        <p>
            <label for="mescio_ai_description" style="font-weight:600;display:block;margin-bottom:4px">
                <?php esc_html_e( 'Short description', 'mescio-for-agents' ); ?>
                <span style="font-weight:normal;color:#888">(<?php esc_html_e( 'used in /llms.txt and YAML front matter — 1-2 sentences', 'mescio-for-agents' ); ?>)</span>
            </label>
            <textarea
                id="mescio_ai_description"
                name="mescio_ai_description"
                rows="3"
                style="width:100%;font-family:monospace;font-size:13px"
            ><?php echo esc_textarea( $description ); ?></textarea>
        </p>

        <p style="margin-top:16px">
            <label for="mescio_ai_content" style="font-weight:600;display:block;margin-bottom:4px">
                <?php esc_html_e( 'Full Markdown content override', 'mescio-for-agents' ); ?>
                <span style="font-weight:normal;color:#888">(<?php esc_html_e( 'replaces the auto-extracted body — supports Markdown', 'mescio-for-agents' ); ?>)</span>
            </label>
            <textarea
                id="mescio_ai_content"
                name="mescio_ai_content"
                rows="14"
                style="width:100%;font-family:monospace;font-size:13px"
                placeholder="<?php esc_attr_e( 'Leave blank to use automatic extraction from the page content.', 'mescio-for-agents' ); ?>"
            ><?php echo esc_textarea( $content ); ?></textarea>
        </p>
        <p style="color:#888;font-size:12px;margin-top:4px">
            <?php esc_html_e( 'Tip: paste clean Markdown here to bypass Elementor/page-builder noise. Supports headings, tables, lists, bold, links.', 'mescio-for-agents' ); ?>
        </p>
        <?php
    }

    public static function save_metabox( int $post_id ): void {
        $nonce = isset( $_POST['mescio_meta_nonce'] )
            ? sanitize_text_field( wp_unslash( $_POST['mescio_meta_nonce'] ) )
            : '';
        if ( ! wp_verify_nonce( $nonce, 'mescio_save_meta_' . $post_id ) ) {
            return;
        }
        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }
        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }
        $post_type = get_post_type( $post_id );
        $cap       = ( $post_type === 'page' ) ? 'edit_page' : 'edit_post';
        if ( ! current_user_can( $cap, $post_id ) ) {
            return;
        }

        if ( isset( $_POST['mescio_ai_description'] ) ) {
            $desc = sanitize_textarea_field( wp_unslash( $_POST['mescio_ai_description'] ) );
            if ( $desc !== '' ) {
                update_post_meta( $post_id, Mescio_For_Agents_Markdown::META_DESCRIPTION, $desc );
            } else {
                delete_post_meta( $post_id, Mescio_For_Agents_Markdown::META_DESCRIPTION );
            }
        }

        if ( isset( $_POST['mescio_ai_content'] ) ) {
            $body = sanitize_textarea_field( wp_unslash( $_POST['mescio_ai_content'] ) );
            if ( $body !== '' ) {
                update_post_meta( $post_id, Mescio_For_Agents_Markdown::META_CONTENT, $body );
            } else {
                delete_post_meta( $post_id, Mescio_For_Agents_Markdown::META_CONTENT );
            }
        }
    }

    // ── Settings page ─────────────────────────────────────────────────────────

    public static function settings_page(): void {
        $primary      = get_option( 'mescio_primary_lang', '' ) ?: Mescio_For_Agents_I18n::detect_site_language();
        $extra        = (array) get_option( 'mescio_extra_langs', [] );
        $all_langs    = Mescio_For_Agents_I18n::SUPPORTED_LANGUAGES;
        $active_langs = array_unique( array_filter( array_merge( [ $primary ], $extra ), static fn( $c ) => isset( $all_langs[ $c ] ) ) );

        $integrations = [];
        if ( function_exists( 'icl_get_languages' ) )  $integrations[] = '&#x2705; WPML';
        if ( function_exists( 'pll_languages_list' ) )  $integrations[] = '&#x2705; Polylang';
        if ( class_exists( 'TRP_Translate_Press' ) )    $integrations[] = '&#x2705; TranslatePress';
        if ( function_exists( 'wc_get_product' ) )      $integrations[] = '&#x2705; WooCommerce';

        $llms_url  = esc_url( home_url( '/llms.txt' ) );
        $full_url  = esc_url( home_url( '/llms-full.txt' ) );
        ?>
        <div class="wrap">

        <h1 style="display:flex;align-items:center;gap:10px">
            <span style="font-size:26px">&#x1F916;</span> Mescio for Agents
            <span style="font-size:12px;font-weight:normal;background:#2271b1;color:#fff;padding:2px 8px;border-radius:12px">v<?php echo esc_html( Mescio_For_Agents::VERSION ); ?></span>
        </h1>
        <p style="max-width:680px;color:#444">
            <?php esc_html_e( 'Silently serves your WordPress content as clean Markdown to AI agents and GPT crawlers via HTTP content negotiation (Accept: text/markdown). Human visitors are completely unaffected.', 'mescio-for-agents' ); ?>
        </p>

        <?php if ( ! empty( $active_langs ) ) : ?>
        <div style="background:#f0f6ff;border:1px solid #c5d9f7;border-radius:6px;padding:12px 16px;margin:16px 0 0;max-width:680px">
            <strong><?php esc_html_e( 'Active languages:', 'mescio-for-agents' ); ?></strong>
            <?php foreach ( $active_langs as $lc ) :
                [ $flag, $native ] = $all_langs[ $lc ];
            ?>
                <span style="margin-left:8px;padding:2px 8px;background:#fff;border:1px solid #c5d9f7;border-radius:12px;font-size:13px">
                    <?php echo esc_html( $flag . ' ' . $native ); ?>
                    <code style="font-size:11px;color:#666"><?php echo esc_html( $lc ); ?></code>
                    <?php if ( $lc === $primary ) { echo '<em style="color:#2271b1;font-size:11px"> ' . esc_html__( 'primary', 'mescio-for-agents' ) . '</em>'; } ?>
                </span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ( ! empty( $integrations ) ) : ?>
        <div style="margin:12px 0 0;font-size:13px;color:#444">
            <strong><?php esc_html_e( 'Detected plugins:', 'mescio-for-agents' ); ?></strong>
            <?php echo implode( ' &nbsp; ', array_map( 'esc_html', $integrations ) ); ?>
        </div>
        <?php endif; ?>

        <hr style="margin:24px 0">

        <form method="post" action="options.php" style="max-width:780px">
            <?php settings_fields( 'mescio_settings' ); do_settings_sections( 'mescio-for-agents' ); ?>
            <?php Mescio_For_Agents_Content_Signals::render_settings_section(); ?>
            <?php submit_button( esc_html__( 'Save settings', 'mescio-for-agents' ) ); ?>
        </form>

        <hr style="margin:24px 0">

        <h2><?php esc_html_e( 'Quick Links', 'mescio-for-agents' ); ?></h2>
        <table class="widefat" style="max-width:720px;border-radius:6px;overflow:hidden">
            <thead><tr>
                <th><?php esc_html_e( 'URL', 'mescio-for-agents' ); ?></th>
                <th><?php esc_html_e( 'Description', 'mescio-for-agents' ); ?></th>
            </tr></thead>
            <tbody>
                <tr>
                    <td><a href="<?php echo $llms_url; ?>" target="_blank"><code><?php echo esc_html( home_url( '/llms.txt' ) ); ?></code></a></td>
                    <td><?php esc_html_e( 'Index of all content — links + descriptions (for AI agents)', 'mescio-for-agents' ); ?></td>
                </tr>
                <tr>
                    <td><a href="<?php echo $full_url; ?>" target="_blank"><code><?php echo esc_html( home_url( '/llms-full.txt' ) ); ?></code></a></td>
                    <td><?php esc_html_e( 'Full site content in Markdown — for RAG pipelines', 'mescio-for-agents' ); ?></td>
                </tr>
                <tr>
                    <td><a href="<?php echo esc_url( home_url( '/agents.txt' ) ); ?>" target="_blank"><code><?php echo esc_html( home_url( '/agents.txt' ) ); ?></code></a></td>
                    <td><?php esc_html_e( 'Access policy for AI agents (IETF draft)', 'mescio-for-agents' ); ?></td>
                </tr>
                <tr>
                    <td><a href="<?php echo esc_url( rest_url( 'mescio-for-agents/v1/context' ) ); ?>" target="_blank"><code>/v1/context</code></a></td>
                    <td><?php esc_html_e( 'Site metadata + llms.txt in JSON (for MCP servers)', 'mescio-for-agents' ); ?></td>
                </tr>
                <tr>
                    <td><a href="<?php echo esc_url( rest_url( 'mescio-for-agents/v1/openapi' ) ); ?>" target="_blank"><code>/v1/openapi</code></a></td>
                    <td><?php esc_html_e( 'OpenAPI schema — import into any AI tool', 'mescio-for-agents' ); ?></td>
                </tr>
            </tbody>
        </table>

        <hr style="margin:24px 0">

        <?php self::render_api_examples( $primary ); ?>

        </div>
        <?php
    }

    // ── API Examples panel ────────────────────────────────────────────────────

    private static function render_api_examples( string $primary ): void {
        ?>
        <h2><?php esc_html_e( 'API Examples', 'mescio-for-agents' ); ?></h2>
        <p style="color:#555;max-width:680px"><?php esc_html_e( 'Ready-to-use examples for each endpoint. All URLs are generated from your site.', 'mescio-for-agents' ); ?></p>

        <style>
        .mescio-tabs{display:flex;gap:4px;margin-bottom:0;flex-wrap:wrap}
        .mescio-tabs button{background:#f0f0f1;border:1px solid #c3c4c7;border-bottom:none;padding:8px 16px;border-radius:4px 4px 0 0;cursor:pointer;font-size:13px;font-weight:600;color:#50575e}
        .mescio-tabs button.active{background:#fff;color:#2271b1;border-bottom:1px solid #fff;margin-bottom:-1px;z-index:1}
        .mescio-tabs button:hover:not(.active){background:#e0e0e0}
        .mescio-panel{display:none;border:1px solid #c3c4c7;border-radius:0 4px 4px 4px;padding:20px 24px;background:#fff;max-width:840px}
        .mescio-panel.active{display:block}
        .mescio-panel h4{margin:20px 0 6px;font-size:12px;color:#3c434a;text-transform:uppercase;letter-spacing:.5px}
        .mescio-panel h4:first-child{margin-top:0}
        .mescio-pre-wrap{position:relative;margin-bottom:4px}
        .mescio-code{background:#1e1e1e;color:#d4d4d4;padding:14px 18px;border-radius:6px;font-size:12.5px;line-height:1.6;white-space:pre;overflow-x:auto;font-family:monospace;margin:0;display:block}
        .mescio-copy{position:absolute;top:8px;right:10px;background:#3a3a3a;border:none;color:#ccc;padding:3px 10px;border-radius:4px;cursor:pointer;font-size:11px}
        .mescio-copy:hover{background:#555;color:#fff}
        .mescio-response{background:#f6f7f7;border:1px solid #ddd;border-radius:6px;padding:12px 16px;font-size:12px;font-family:monospace;color:#3c434a;margin-top:8px;white-space:pre;overflow-x:auto}
        </style>

        <div class="mescio-tabs">
            <button class="active" onclick="mescioTab(event,'tab-negotiate')"><?php esc_html_e( 'Content Negotiation', 'mescio-for-agents' ); ?></button>
            <button onclick="mescioTab(event,'tab-markdown')">/markdown</button>
            <button onclick="mescioTab(event,'tab-search')">/search</button>
            <button onclick="mescioTab(event,'tab-page')">/page</button>
            <button onclick="mescioTab(event,'tab-context')">/context</button>
            <button onclick="mescioTab(event,'tab-llms')">llms.txt</button>
            <button onclick="mescioTab(event,'tab-python')">Python</button>
            <button onclick="mescioTab(event,'tab-js')">JavaScript</button>
        </div>

        <!-- Content Negotiation -->
        <div id="tab-negotiate" class="mescio-panel active">
            <h4><?php esc_html_e( 'Any page — curl', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( home_url( '/' ) ); ?>" \
  -H "Accept: text/markdown"</code></div>
            <div class="mescio-response">HTTP/2 200
Content-Type: text/markdown; charset=utf-8
Content-Language: <?php echo esc_html( $primary ); ?>

Vary: Accept
X-Markdown-Tokens: 312

---
title: "..."
lang: "<?php echo esc_html( $primary ); ?>"
---

# <?php esc_html_e( 'Page title', 'mescio-for-agents' ); ?>

...</div>
            <h4><?php esc_html_e( 'HEAD — check Markdown availability', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( home_url( '/' ) ); ?>" \
  -H "Accept: text/markdown" -I</code></div>
            <h4><?php esc_html_e( 'With quality factor', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( home_url( '/' ) ); ?>" \
  -H "Accept: text/markdown;q=0.9, text/html;q=0.5"</code></div>
        </div>

        <!-- /markdown -->
        <div id="tab-markdown" class="mescio-panel">
            <h4><?php esc_html_e( 'By post ID', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/markdown?id=1' ) ); ?>"</code></div>
            <h4><?php esc_html_e( 'By URL', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/markdown' ) ); ?>?url=<?php echo esc_url( home_url( '/sample-page/' ) ); ?>"</code></div>
            <div class="mescio-response">HTTP/2 200
Content-Type: text/markdown; charset=utf-8
Content-Language: <?php echo esc_html( $primary ); ?>

X-Markdown-Tokens: 487

---
title: "Sample page"
lang: "<?php echo esc_html( $primary ); ?>"
---

# Sample page
...</div>
        </div>

        <!-- /search -->
        <div id="tab-search" class="mescio-panel">
            <h4><?php esc_html_e( 'Full-text search', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/search?q=consulente&per_page=5' ) ); ?>"</code></div>
            <h4><?php esc_html_e( 'Filter by post type', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/search?q=software&type=page' ) ); ?>"</code></div>
            <div class="mescio-response">{
  "query": "consulente",
  "results": [{
    "id": 42,
    "title": "About Me",
    "url": "<?php echo esc_html( home_url( '/about-me/' ) ); ?>",
    "type": "page",
    "description": "<?php esc_html_e( 'Short description...', 'mescio-for-agents' ); ?>",
    "markdown_url": "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/markdown?id=42' ) ); ?>",
    "estimated_tokens": 820
  }]
}</div>
        </div>

        <!-- /page -->
        <div id="tab-page" class="mescio-panel">
            <h4><?php esc_html_e( 'By slug', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/page?slug=about-me' ) ); ?>"</code></div>
            <h4><?php esc_html_e( 'By ID', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/page?id=1' ) ); ?>"</code></div>
            <div class="mescio-response">{
  "id": 42, "title": "About Me", "slug": "about-me",
  "markdown": "---\ntitle: \"About Me\"\n---\n\n# About Me\n...",
  "markdown_tokens": 820,
  "language": "<?php echo esc_html( $primary ); ?>"
}</div>
        </div>

        <!-- /context -->
        <div id="tab-context" class="mescio-panel">
            <h4><?php esc_html_e( 'Site context — for MCP servers and AI tools', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/context' ) ); ?>"</code></div>
            <div class="mescio-response">{
  "site": "<?php echo esc_html( get_bloginfo( 'name' ) ); ?>",
  "version": "<?php echo esc_html( Mescio_For_Agents::VERSION ); ?>",
  "markdown_tokens": 1240,
  "content": "# <?php echo esc_html( get_bloginfo( 'name' ) ); ?>\n\n> ..."
}</div>
            <h4>OpenAPI schema</h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/openapi' ) ); ?>"</code></div>
        </div>

        <!-- llms.txt -->
        <div id="tab-llms" class="mescio-panel">
            <h4><?php esc_html_e( 'Index — for AI crawlers', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( home_url( '/llms.txt' ) ); ?>"</code></div>
            <h4><?php esc_html_e( 'Full content — for RAG pipelines', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">curl "<?php echo esc_html( home_url( '/llms-full.txt' ) ); ?>"</code></div>
            <h4><?php esc_html_e( 'Paginated — for large sites', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code"># First chunk (posts 1–50)
curl "<?php echo esc_html( home_url( '/llms-full.txt?limit=50&offset=0' ) ); ?>"

# Response headers tell you what's next:
# X-LLMS-Total-Posts: 280
# X-LLMS-Limit: 50
# X-LLMS-Offset: 0
# X-LLMS-Next: <?php echo esc_html( home_url( '/llms-full.txt?limit=50&offset=50' ) ); ?>

# Next chunk
curl "<?php echo esc_html( home_url( '/llms-full.txt?limit=50&offset=50' ) ); ?>"</code></div>
            <h4><?php esc_html_e( 'Python — paginate all chunks', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">import httpx

limit, offset, pages = 50, 0, []
while True:
    r = httpx.get("<?php echo esc_html( home_url( '/llms-full.txt' ) ); ?>",
                  params={"limit": limit, "offset": offset})
    pages.append(r.text)
    next_url = r.headers.get("x-llms-next")
    if not next_url:
        break
    offset += limit

full_content = "
".join(pages)
print(f"Fetched {len(pages)} chunks, ~{len(full_content)//4} tokens total")</code></div>
        </div>

        <!-- Python -->
        <div id="tab-python" class="mescio-panel">
            <h4><?php esc_html_e( 'Content negotiation', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">import httpx

r = httpx.get(
    "<?php echo esc_html( home_url( '/' ) ); ?>",
    headers={"Accept": "text/markdown"}
)
print(r.headers["content-language"])   # &rarr; "<?php echo esc_html( $primary ); ?>"
print(r.headers["x-markdown-tokens"])
print(r.text)</code></div>

            <h4><?php esc_html_e( 'Search + fetch Markdown for LLM', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">import httpx, anthropic

results = httpx.get(
    "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/search' ) ); ?>",
    params={"q": "consulente", "per_page": 3}
).json()["results"]

md = httpx.get(results[0]["markdown_url"]).text

client = anthropic.Anthropic()
response = client.messages.create(
    model="claude-opus-4-5",
    max_tokens=1024,
    messages=[{"role": "user", "content": md + "\n\nSummarize this page."}]
)
print(response.content[0].text)</code></div>
        </div>

        <!-- JavaScript -->
        <div id="tab-js" class="mescio-panel">
            <h4><?php esc_html_e( 'Fetch page as Markdown', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">const res = await fetch("<?php echo esc_html( home_url( '/' ) ); ?>", {
  headers: { "Accept": "text/markdown" }
});
const markdown = await res.text();
console.log(res.headers.get("x-markdown-tokens"));</code></div>

            <h4><?php esc_html_e( 'Search endpoint', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">const { results } = await fetch(
  "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/search' ) ); ?>?q=consulente&per_page=5"
).then(r => r.json());

const pages = await Promise.all(
  results.map(r => fetch(r.markdown_url).then(r => r.text()))
);</code></div>

            <h4><?php esc_html_e( 'MCP-style context fetch', 'mescio-for-agents' ); ?></h4>
            <div class="mescio-pre-wrap"><code class="mescio-code">const ctx = await fetch(
  "<?php echo esc_html( rest_url( 'mescio-for-agents/v1/context' ) ); ?>"
).then(r => r.json());
console.log(`~${ctx.markdown_tokens} tokens`);</code></div>
        </div>

        <script>
        function mescioTab(e, id) {
            document.querySelectorAll('.mescio-panel').forEach(p => p.classList.remove('active'));
            document.querySelectorAll('.mescio-tabs button').forEach(b => b.classList.remove('active'));
            document.getElementById(id).classList.add('active');
            e.currentTarget.classList.add('active');
        }
        document.querySelectorAll('.mescio-pre-wrap').forEach(function(wrap) {
            var code = wrap.querySelector('.mescio-code');
            if (!code) return;
            var btn = document.createElement('button');
            btn.className = 'mescio-copy';
            btn.textContent = '<?php echo esc_js( __( 'Copy', 'mescio-for-agents' ) ); ?>';
            btn.onclick = function() {
                navigator.clipboard.writeText(code.textContent.trim()).then(function() {
                    btn.textContent = '<?php echo esc_js( __( 'Copied!', 'mescio-for-agents' ) ); ?>';
                    setTimeout(function() {
                        btn.textContent = '<?php echo esc_js( __( 'Copy', 'mescio-for-agents' ) ); ?>';
                    }, 1500);
                });
            };
            wrap.appendChild(btn);
        });
        </script>
        <?php
    }
}
