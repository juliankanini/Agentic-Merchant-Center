<?php
/**
 * Dashboard widget showing AI-Readiness Score.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class AIREWP_Dashboard {

    public function __construct() {
        add_action( 'wp_dashboard_setup', [ $this, 'add_widget' ] );
    }

    public function add_widget(): void {
        wp_add_dashboard_widget(
            'airewp_dashboard',
            __( 'AI-Readiness Score', 'ai-ready-wp' ),
            [ $this, 'render_widget' ]
        );
    }

    public function render_widget(): void {
        $settings = AI_Ready_WP::get_settings();
        $score    = self::calculate_score( $settings );
        $checks   = self::get_checks( $settings );

        ?>
        <div class="airewp-widget">
            <div class="airewp-widget-score" style="text-align:center;margin:10px 0;">
                <span style="font-size:48px;font-weight:bold;color:<?php echo esc_attr( self::get_score_color( $score ) ); ?>">
                    <?php echo esc_html( $score ); ?></span><span style="font-size:20px;color:#666">/10</span>
            </div>
            <p style="text-align:center;color:#666;margin-bottom:15px;">
                <?php echo esc_html( self::get_score_message( $score ) ); ?>
            </p>
            <table class="widefat" style="border:0">
                <?php foreach ( $checks as $check ) : ?>
                    <tr>
                        <td style="width:30px;border:0">
                            <?php
                            echo wp_kses(
                                $check['pass']
                                    ? '<span style="color:#46b450">&#10003;</span>'
                                    : '<span style="color:#dc3232">&#10007;</span>',
                                [ 'span' => [ 'style' => [] ] ]
                            );
                            ?>
                        </td>
                        <td style="border:0"><?php echo esc_html( $check['label'] ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </table>
            <p style="text-align:center;margin-top:15px;">
                <a href="<?php echo esc_url( admin_url( 'options-general.php?page=ai-ready-wp' ) ); ?>" class="button button-primary">
                    <?php esc_html_e( 'Open Settings', 'ai-ready-wp' ); ?>
                </a>
            </p>
        </div>
        <?php
    }

    /**
     * Calculate AI-Readiness score (0-10).
     */
    public static function calculate_score( array $settings ): int {
        $checks = self::get_checks( $settings );
        $passed = count( array_filter( $checks, fn( $c ) => $c['pass'] ) );
        return (int) round( ( $passed / count( $checks ) ) * 10 );
    }

    /**
     * Get all readiness checks.
     *
     * @return array<array{label: string, pass: bool}>
     */
    public static function get_checks( array $settings ): array {
        global $wp_filesystem;
        if ( empty( $wp_filesystem ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
            WP_Filesystem();
        }

        return [
            [
                'label' => __( 'agents.json exists', 'ai-ready-wp' ),
                'pass'  => $settings['enable_agents_json'] && $wp_filesystem->exists( AIREWP_ROOT_PATH . '.well-known/agents.json' ),
            ],
            [
                'label' => __( 'agent-card.json exists', 'ai-ready-wp' ),
                'pass'  => $settings['enable_agent_card'] && $wp_filesystem->exists( AIREWP_ROOT_PATH . '.well-known/agent-card.json' ),
            ],
            [
                'label' => __( 'llms.txt exists', 'ai-ready-wp' ),
                'pass'  => $settings['enable_llms_txt'] && $wp_filesystem->exists( AIREWP_ROOT_PATH . 'llms.txt' ),
            ],
            [
                'label' => __( 'JSON-LD schemas enabled', 'ai-ready-wp' ),
                'pass'  => (bool) $settings['enable_json_ld'],
            ],
            [
                'label' => __( 'AI bot policy set', 'ai-ready-wp' ),
                'pass'  => ! empty( $settings['enable_robots_ai'] ),
            ],
            [
                'label' => __( 'Company name set', 'ai-ready-wp' ),
                'pass'  => ! empty( $settings['company_name'] ),
            ],
            [
                'label' => __( 'Description set', 'ai-ready-wp' ),
                'pass'  => ! empty( $settings['company_desc'] ),
            ],
            [
                'label' => __( 'Contact email set', 'ai-ready-wp' ),
                'pass'  => ! empty( $settings['company_email'] ),
            ],
            [
                'label' => __( 'Services defined', 'ai-ready-wp' ),
                'pass'  => ! empty( $settings['services'] ),
            ],
            [
                'label' => __( 'Logo URL set', 'ai-ready-wp' ),
                'pass'  => ! empty( $settings['company_logo'] ),
            ],
            [
                'label' => __( 'IndexNow enabled', 'ai-ready-wp' ),
                'pass'  => $settings['enable_indexnow'] && ! empty( $settings['indexnow_key'] ),
            ],
        ];
    }

    public static function get_score_message( int $score ): string {
        if ( $score >= 9 ) {
            return __( 'Excellent! Your site is fully AI-ready.', 'ai-ready-wp' );
        }
        if ( $score >= 7 ) {
            return __( 'Good — a few items left to complete.', 'ai-ready-wp' );
        }
        if ( $score >= 4 ) {
            return __( 'Getting there — fill in the missing settings.', 'ai-ready-wp' );
        }
        return __( 'Just getting started — configure your settings to improve.', 'ai-ready-wp' );
    }

    public static function get_score_color( int $score ): string {
        if ( $score >= 8 ) {
            return '#46b450';
        }
        if ( $score >= 5 ) {
            return '#f0b849';
        }
        return '#dc3232';
    }
}
