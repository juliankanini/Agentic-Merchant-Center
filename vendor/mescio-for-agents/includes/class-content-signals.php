<?php
/**
 * Content Signals
 *
 * Implements the Content Signals draft spec (draft-romm-aipref-contentsignals)
 * which lets site owners declare AI content usage preferences in two places:
 *
 *   1. robots.txt  — global site-level declaration via the `Content-Signal:` directive
 *   2. HTTP headers — per-response declaration on Markdown and REST responses
 *
 * Default values (configurable from Settings → Mescio for Agents):
 *   ai-train : no   (conservative — protects owners who install without reading docs)
 *   search   : yes  (neutral — no owner wants to disappear from search)
 *   ai-input : yes  (intentional — this is literally why the plugin exists)
 *
 * Developers can override at runtime:
 *   add_filter( 'mescio_content_signals', function( $signals ) {
 *       $signals['ai-train'] = 'yes';
 *       return $signals;
 *   } );
 *
 * @package Mescio_For_Agents
 */

defined( 'ABSPATH' ) || exit;

class Mescio_For_Agents_Content_Signals {

    /** Option key storing the three signal values. */
    const OPTION_KEY = 'mescio_content_signals';

    /** Signal keys supported by the spec. */
    const SIGNAL_KEYS = [ 'ai-train', 'search', 'ai-input' ];

    /** Conservative defaults. */
    const DEFAULTS = [
        'ai-train' => 'no',
        'search'   => 'yes',
        'ai-input' => 'yes',
    ];

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Return the active signals as an associative array.
     * Values are always 'yes' or 'no'.
     *
     * @return array<string,string>
     */
    public static function get(): array {
        $stored   = (array) get_option( self::OPTION_KEY, [] );
        $merged   = array_merge( self::DEFAULTS, $stored );
        // Sanitise: only allow 'yes' or 'no' per key
        $signals  = [];
        foreach ( self::SIGNAL_KEYS as $key ) {
            $signals[ $key ] = ( isset( $merged[ $key ] ) && $merged[ $key ] === 'yes' ) ? 'yes' : 'no';
        }
        return (array) apply_filters( 'mescio_content_signals', $signals );
    }

    /**
     * Build the Content-Signal header/directive string, e.g.
     *   "ai-train=no, search=yes, ai-input=yes"
     */
    public static function to_string(): string {
        $parts = [];
        foreach ( self::get() as $key => $value ) {
            $parts[] = $key . '=' . $value;
        }
        return implode( ', ', $parts );
    }

    /**
     * Emit Content-Signal as an HTTP header.
     * Call this inside any serve() / callback that outputs a response.
     */
    public static function emit_header(): void {
        header( 'Content-Signal: ' . self::to_string() );
    }

    // ── robots.txt integration ────────────────────────────────────────────────

    /**
     * Append Content-Signal directive to WordPress-generated robots.txt.
     * Hooked on `robots_txt` filter.
     *
     * @param string $output  Existing robots.txt content.
     * @param bool   $public  Whether the site is public.
     * @return string
     */
    public static function append_to_robots( string $output, bool $public ): string {
        // Only inject on public sites
        if ( ! $public ) {
            return $output;
        }
        $signal_line = 'Content-Signal: ' . self::to_string();
        // Avoid duplicates on repeated calls
        if ( str_contains( $output, 'Content-Signal:' ) ) {
            return $output;
        }
        return $output . "\n" . $signal_line . "\n";
    }

    // ── Admin settings ────────────────────────────────────────────────────────

    /**
     * Register settings fields for the Content Signals section.
     * Called from Mescio_For_Agents_Admin::register_settings().
     */
    public static function register_settings(): void {
        register_setting(
            'mescio_settings',
            self::OPTION_KEY,
            [ 'sanitize_callback' => [ __CLASS__, 'sanitize_option' ] ]
        );
    }

    /**
     * Sanitise the option before saving.
     *
     * @param mixed $input
     * @return array<string,string>
     */
    public static function sanitize_option( $input ): array {
        $clean = [];
        foreach ( self::SIGNAL_KEYS as $key ) {
            $clean[ $key ] = ( isset( $input[ $key ] ) && $input[ $key ] === 'yes' ) ? 'yes' : 'no';
        }
        return $clean;
    }

    /**
     * Render the Content Signals settings section inside the admin page.
     * Called from Mescio_For_Agents_Admin::settings_page().
     */
    public static function render_settings_section(): void {
        $signals = self::get();
        $preview = self::to_string();
        ?>
        <div class="mescio-section">
            <h2>📡 <?php esc_html_e( 'Content Signals', 'mescio-for-agents' ); ?></h2>
            <p class="description">
                <?php esc_html_e( 'Declare AI content usage preferences following the Content Signals draft spec. These are published in your robots.txt and in the HTTP headers of every Markdown response.', 'mescio-for-agents' ); ?>
                <a href="https://contentsignals.org/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'mescio-for-agents' ); ?></a>
            </p>

            <table class="form-table" role="presentation">
                <tr>
                    <th scope="row">
                        <label><?php esc_html_e( 'ai-train', 'mescio-for-agents' ); ?></label>
                    </th>
                    <td>
                        <select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[ai-train]">
                            <option value="no"  <?php selected( $signals['ai-train'], 'no'  ); ?>><?php esc_html_e( 'no — do not use for AI training', 'mescio-for-agents' ); ?></option>
                            <option value="yes" <?php selected( $signals['ai-train'], 'yes' ); ?>><?php esc_html_e( 'yes — allow AI training', 'mescio-for-agents' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( 'Whether AI systems may use this content to train models.', 'mescio-for-agents' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label><?php esc_html_e( 'search', 'mescio-for-agents' ); ?></label>
                    </th>
                    <td>
                        <select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[search]">
                            <option value="yes" <?php selected( $signals['search'], 'yes' ); ?>><?php esc_html_e( 'yes — allow indexing for search', 'mescio-for-agents' ); ?></option>
                            <option value="no"  <?php selected( $signals['search'], 'no'  ); ?>><?php esc_html_e( 'no — do not index for search', 'mescio-for-agents' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( 'Whether content may be indexed and served in search results.', 'mescio-for-agents' ); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label><?php esc_html_e( 'ai-input', 'mescio-for-agents' ); ?></label>
                    </th>
                    <td>
                        <select name="<?php echo esc_attr( self::OPTION_KEY ); ?>[ai-input]">
                            <option value="yes" <?php selected( $signals['ai-input'], 'yes' ); ?>><?php esc_html_e( 'yes — allow use as AI context/input', 'mescio-for-agents' ); ?></option>
                            <option value="no"  <?php selected( $signals['ai-input'], 'no'  ); ?>><?php esc_html_e( 'no — do not use as AI context/input', 'mescio-for-agents' ); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e( 'Whether AI agents may use this content as context when generating responses.', 'mescio-for-agents' ); ?></p>
                    </td>
                </tr>
            </table>

            <div class="mescio-preview-box" style="margin-top:12px;padding:10px 14px;background:#f6f7f7;border-left:4px solid #2271b1;font-family:monospace;font-size:13px;">
                <strong><?php esc_html_e( 'Preview (robots.txt & HTTP header):', 'mescio-for-agents' ); ?></strong><br>
                Content-Signal: <?php echo esc_html( $preview ); ?>
            </div>
        </div>
        <?php
    }
}
