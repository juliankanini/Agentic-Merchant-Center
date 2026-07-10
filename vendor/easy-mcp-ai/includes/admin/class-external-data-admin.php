<?php
namespace Easy_MCP_AI\Admin;

use Easy_MCP_AI\GSC\GSC_Client;
use Easy_MCP_AI\GA\GA_Client;
use Easy_MCP_AI\Tools\Tool_Registry;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class External_Data_Admin {

    const OPTION_GSC_SITES_CACHE = 'easy_mcp_ai_gsc_sites_cache';
    const OPTION_GA_PROPS_CACHE  = 'easy_mcp_ai_ga_properties_cache';

    




    private static function refresh_gsc_sites_cache(): void {
        try {
            $data = GSC_Client::get( 'https://www.googleapis.com/webmasters/v3/sites' );
            self::write_gsc_sites_cache( $data );
        } catch ( \Throwable $e ) {
            
        }
    }

    



    private static function write_gsc_sites_cache( array $data ): void {
        $sites = array();
        foreach ( $data['siteEntry'] ?? array() as $entry ) {
            $url = $entry['siteUrl'] ?? '';
            if ( '' !== $url ) {
                $sites[] = $url;
            }
        }
        \update_option( self::OPTION_GSC_SITES_CACHE, $sites, false );
        if ( ! empty( $sites ) && '' === \get_option( GSC_Client::OPTION_SITE_URL, '' ) ) {
            \update_option( GSC_Client::OPTION_SITE_URL, $sites[0] );
        }
    }

    




    private static function refresh_ga_properties_cache(): void {
        try {
            $data = GA_Client::get( 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200' );
            self::write_ga_properties_cache( $data );
        } catch ( \Throwable $e ) {
            
        }
    }

    



    private static function write_ga_properties_cache( array $data ): void {
        $properties = array();
        foreach ( $data['accountSummaries'] ?? array() as $account ) {
            $account_name = $account['displayName'] ?? '';
            foreach ( $account['propertySummaries'] ?? array() as $prop ) {
                $resource = $prop['property'] ?? '';
                $id       = ltrim( str_replace( 'properties/', '', $resource ), '/' );
                if ( '' === $id ) {
                    continue;
                }
                $prop_name    = $prop['displayName'] ?? $resource;
                $properties[] = array(
                    'id'    => $id,
                    'label' => $account_name . ' – ' . $prop_name,
                );
            }
        }
        \update_option( self::OPTION_GA_PROPS_CACHE, $properties, false );
        if ( ! empty( $properties ) && '' === \get_option( GA_Client::OPTION_PROPERTY_ID, '' ) ) {
            \update_option( GA_Client::OPTION_PROPERTY_ID, $properties[0]['id'] );
        }
    }

    








    private static function purge_transients_by_prefix( string $prefix ): void {
        global $wpdb;
        $like_value   = $wpdb->esc_like( '_transient_' . $prefix ) . '%';
        $like_timeout = $wpdb->esc_like( '_transient_timeout_' . $prefix ) . '%';
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like_value, $like_timeout ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
    }

    public function __construct() {
        \add_action( 'admin_post_easy_mcp_ai_save_external_data', array( $this, 'handle_save' ) );
        \add_action( 'admin_post_easy_mcp_ai_remove_gsc_key', array( $this, 'handle_remove_key' ) );
        \add_action( 'admin_post_easy_mcp_ai_remove_ga_key', array( $this, 'handle_remove_ga_key' ) );
        \add_action( 'wp_ajax_easy_mcp_ai_gsc_test', array( $this, 'handle_test_connection' ) );
        \add_action( 'wp_ajax_easy_mcp_ai_ga_test', array( $this, 'handle_test_ga_connection' ) );
    }

    public function handle_remove_key(): void {
        if ( ! \current_user_can( 'manage_options' ) ) {
            \wp_die( 'Unauthorized' );
        }
        \check_admin_referer( 'easy_mcp_ai_remove_gsc_key' );

        \delete_option( GSC_Client::OPTION_JSON );
        \delete_option( GSC_Client::OPTION_SITE_URL );
        \delete_option( self::OPTION_GSC_SITES_CACHE );
        \delete_option( 'easy_mcp_ai_disabled_gsc_tools' );
        self::purge_transients_by_prefix( 'easy_mcp_ai_gsc_' );

        
        $all_gsc_names   = array_keys( self::get_gsc_tools() );
        $global_disabled = (array) \get_option( 'easy_mcp_ai_disabled_tools', array() );
        \update_option( 'easy_mcp_ai_disabled_tools', array_values( array_diff( $global_disabled, $all_gsc_names ) ) );

        \wp_safe_redirect( \add_query_arg( 'message', 'removed', \admin_url( 'admin.php?page=easy-mcp-ai-external-data' ) ) );
        exit;
    }

    public function handle_remove_ga_key(): void {
        if ( ! \current_user_can( 'manage_options' ) ) {
            \wp_die( 'Unauthorized' );
        }
        \check_admin_referer( 'easy_mcp_ai_remove_ga_key' );

        \delete_option( GA_Client::OPTION_JSON );
        \delete_option( GA_Client::OPTION_PROPERTY_ID );
        \delete_option( self::OPTION_GA_PROPS_CACHE );
        \delete_option( 'easy_mcp_ai_disabled_ga_tools' );
        
        
        
        self::purge_transients_by_prefix( 'easy_mcp_ai_ga_' );

        
        $all_ga_names    = array_keys( self::get_ga_tools() );
        $global_disabled = (array) \get_option( 'easy_mcp_ai_disabled_tools', array() );
        \update_option( 'easy_mcp_ai_disabled_tools', array_values( array_diff( $global_disabled, $all_ga_names ) ) );

        \wp_safe_redirect( \add_query_arg( 'message', 'ga_removed', \admin_url( 'admin.php?page=easy-mcp-ai-external-data' ) ) );
        exit;
    }

    








    public static function get_gsc_tools(): array {
        static $cached = null;
        if ( null !== $cached ) {
            return $cached;
        }

        $gsc_dir = EASY_MCP_AI_PLUGIN_DIR . 'includes/tools/gsc/';
        if ( is_dir( $gsc_dir ) ) {
            foreach ( (array) glob( $gsc_dir . 'class-*.php' ) as $file ) {
                require_once $file;
            }
        }

        if ( ! class_exists( '\\Easy_MCP_AI\\Tools\\Tool_Registry' ) ) {
            $cached = array();
            return $cached;
        }

        $registry = new Tool_Registry();
        $registry->auto_discover();
        $tools        = array();
        $by_category  = $registry->get_tools_by_category();
        foreach ( $by_category['gsc'] ?? array() as $def ) {
            $tools[ $def['name'] ] = $def['description'] ?? $def['name'];
        }
        $cached = $tools;
        return $cached;
    }

    









    public static function get_ga_tools(): array {
        static $cached = null;
        if ( null !== $cached ) {
            return $cached;
        }

        $ga_dir = EASY_MCP_AI_PLUGIN_DIR . 'includes/tools/ga/';
        if ( is_dir( $ga_dir ) ) {
            foreach ( (array) glob( $ga_dir . 'class-*.php' ) as $file ) {
                require_once $file;
            }
        }

        if ( ! class_exists( '\\Easy_MCP_AI\\Tools\\Tool_Registry' ) ) {
            $cached = array();
            return $cached;
        }

        $registry = new Tool_Registry();
        $registry->auto_discover();
        $tools        = array();
        $by_category  = $registry->get_tools_by_category();
        foreach ( $by_category['ga'] ?? array() as $def ) {
            $tools[ $def['name'] ] = $def['description'] ?? $def['name'];
        }
        $cached = $tools;
        return $cached;
    }

    public function render_page(): void {
        $message            = isset( $_GET['message'] ) ? \sanitize_text_field( \wp_unslash( $_GET['message'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $site_url           = \get_option( GSC_Client::OPTION_SITE_URL, '' );
        $has_json           = ! empty( \get_option( GSC_Client::OPTION_JSON, '' ) );
        $gsc_disabled_tools = (array) \get_option( 'easy_mcp_ai_disabled_gsc_tools', array() );
        $gsc_tools          = self::get_gsc_tools();
        $gsc_sites          = (array) \get_option( self::OPTION_GSC_SITES_CACHE, array() );
        $ga_property_id     = \get_option( GA_Client::OPTION_PROPERTY_ID, '' );
        $has_ga_json        = ! empty( \get_option( GA_Client::OPTION_JSON, '' ) );
        $ga_disabled_tools  = (array) \get_option( 'easy_mcp_ai_disabled_ga_tools', array() );
        $ga_tools           = self::get_ga_tools();
        $ga_properties      = (array) \get_option( self::OPTION_GA_PROPS_CACHE, array() );
        require_once EASY_MCP_AI_PLUGIN_DIR . 'includes/admin/views/external-data.php';
    }

    public function handle_save(): void {
        if ( ! \current_user_can( 'manage_options' ) ) {
            \wp_die( 'Unauthorized' );
        }
        \check_admin_referer( 'easy_mcp_ai_external_data' );

        $redirect_base = \admin_url( 'admin.php?page=easy-mcp-ai-external-data' );

        

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by GSC_Client::validate_site_url() and sanitize_text_field() applied before persist below.
        $site_url_raw = trim( (string) \wp_unslash( $_POST['gsc_default_site_url'] ?? '' ) );
        if ( '' === $site_url_raw ) {
            \delete_option( GSC_Client::OPTION_SITE_URL );
        } else {
            try {
                
                
                
                $validated = GSC_Client::validate_site_url( $site_url_raw );
                \update_option( GSC_Client::OPTION_SITE_URL, \sanitize_text_field( $validated ) );
            } catch ( \InvalidArgumentException $e ) {
                \wp_safe_redirect( \add_query_arg( 'message', 'gsc_site_url_invalid', $redirect_base ) );
                exit;
            }
        }

        
        
        
        
        
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $json_raw = trim( (string) \wp_unslash( $_POST['gsc_service_account_json'] ?? '' ) );
        if ( ! empty( $json_raw ) ) {
            $decoded = json_decode( $json_raw, true );
            if ( ! is_array( $decoded ) ) {
                \wp_safe_redirect( \add_query_arg( 'message', 'json_invalid', $redirect_base ) );
                exit;
            }
            if ( ( $decoded['type'] ?? '' ) !== 'service_account' ) {
                \wp_safe_redirect( \add_query_arg( 'message', 'json_wrong_type', $redirect_base ) );
                exit;
            }
            foreach ( array( 'private_key', 'client_email', 'token_uri' ) as $field ) {
                if ( empty( $decoded[ $field ] ) ) {
                    \wp_safe_redirect( \add_query_arg( 'message', 'json_missing_field', $redirect_base ) );
                    exit;
                }
            }
            \update_option( GSC_Client::OPTION_JSON, GSC_Client::encrypt( $json_raw ), false );
            
            
            
            self::purge_transients_by_prefix( 'easy_mcp_ai_gsc_' );
            self::refresh_gsc_sites_cache();
        }

        
        if ( \get_option( GSC_Client::OPTION_JSON, '' ) !== '' ) {
            self::refresh_gsc_sites_cache();
        }

        $gsc_tools     = self::get_gsc_tools();
        $all_gsc_names = array_keys( $gsc_tools );
        if ( isset( $_POST['gsc_enabled_tools'] ) ) {
            $checked_gsc = array_map( '\sanitize_key', (array) \wp_unslash( $_POST['gsc_enabled_tools'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via array_map( 'sanitize_key', ... )
        } elseif ( ! empty( $json_raw ) ) {
            
            $checked_gsc = $all_gsc_names;
        } else {
            $checked_gsc = array();
        }
        $disabled_gsc  = array();
        foreach ( $all_gsc_names as $tool_name ) {
            if ( ! in_array( $tool_name, $checked_gsc, true ) ) {
                $disabled_gsc[] = $tool_name;
            }
        }
        \update_option( 'easy_mcp_ai_disabled_gsc_tools', $disabled_gsc );

        

        
        
        
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by GA_Client::normalize_property() which throws on malformed input.
        $ga_property_raw = trim( (string) \wp_unslash( $_POST['ga_default_property_id'] ?? '' ) );
        if ( '' === $ga_property_raw ) {
            \delete_option( GA_Client::OPTION_PROPERTY_ID );
        } else {
            try {
                $normalized = GA_Client::normalize_property( $ga_property_raw );
                \update_option( GA_Client::OPTION_PROPERTY_ID, $normalized );
            } catch ( \RuntimeException $e ) {
                \wp_safe_redirect( \add_query_arg( 'message', 'ga_property_invalid', $redirect_base ) );
                exit;
            }
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $ga_json_raw = trim( (string) \wp_unslash( $_POST['ga_service_account_json'] ?? '' ) );
        if ( ! empty( $ga_json_raw ) ) {
            $decoded = json_decode( $ga_json_raw, true );
            if ( ! is_array( $decoded ) ) {
                \wp_safe_redirect( \add_query_arg( 'message', 'ga_json_invalid', $redirect_base ) );
                exit;
            }
            if ( ( $decoded['type'] ?? '' ) !== 'service_account' ) {
                \wp_safe_redirect( \add_query_arg( 'message', 'ga_json_wrong_type', $redirect_base ) );
                exit;
            }
            foreach ( array( 'private_key', 'client_email', 'token_uri' ) as $field ) {
                if ( empty( $decoded[ $field ] ) ) {
                    \wp_safe_redirect( \add_query_arg( 'message', 'ga_json_missing_field', $redirect_base ) );
                    exit;
                }
            }
            \update_option( GA_Client::OPTION_JSON, GA_Client::encrypt( $ga_json_raw ), false );
            self::purge_transients_by_prefix( 'easy_mcp_ai_ga_' );
            self::refresh_ga_properties_cache();
        }

        if ( \get_option( GA_Client::OPTION_JSON, '' ) !== '' ) {
            self::refresh_ga_properties_cache();
        }

        $ga_tools     = self::get_ga_tools();
        $all_ga_names = array_keys( $ga_tools );
        if ( isset( $_POST['ga_enabled_tools'] ) ) {
            $checked_ga = array_map( '\sanitize_key', (array) \wp_unslash( $_POST['ga_enabled_tools'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized via array_map( 'sanitize_key', ... )
        } elseif ( ! empty( $ga_json_raw ) ) {
            
            $checked_ga = $all_ga_names;
        } else {
            $checked_ga = array();
        }
        $disabled_ga  = array();
        foreach ( $all_ga_names as $tool_name ) {
            if ( ! in_array( $tool_name, $checked_ga, true ) ) {
                $disabled_ga[] = $tool_name;
            }
        }
        \update_option( 'easy_mcp_ai_disabled_ga_tools', $disabled_ga );

        

        $global_disabled = (array) \get_option( 'easy_mcp_ai_disabled_tools', array() );
        $other_disabled  = array_values( array_diff( $global_disabled, $all_gsc_names, $all_ga_names ) );
        \update_option(
            'easy_mcp_ai_disabled_tools',
            array_values( array_unique( array_merge( $other_disabled, $disabled_gsc, $disabled_ga ) ) )
        );

        \wp_safe_redirect( \add_query_arg( 'message', 'saved', $redirect_base ) );
        exit;
    }

    public function handle_test_connection(): void {
        if ( ! \current_user_can( 'manage_options' ) || ! \check_ajax_referer( 'easy_mcp_ai_gsc_test', 'nonce', false ) ) {
            \wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
        }
        try {
            $data  = GSC_Client::get( 'https://www.googleapis.com/webmasters/v3/sites', true );
            $count = count( $data['siteEntry'] ?? array() );
            self::write_gsc_sites_cache( $data );
            \wp_send_json_success( array( 'message' => "Connected. Found {$count} propert" . ( 1 === $count ? 'y' : 'ies' ) . '.' ) );
        } catch ( \RuntimeException $e ) {
            \wp_send_json_error( array( 'message' => $e->getMessage() ) );
        }
    }

    public function handle_test_ga_connection(): void {
        if ( ! \current_user_can( 'manage_options' ) || ! \check_ajax_referer( 'easy_mcp_ai_ga_test', 'nonce', false ) ) {
            \wp_send_json_error( array( 'message' => 'Unauthorized' ), 403 );
        }
        try {
            $data     = GA_Client::get( 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries?pageSize=200', true );
            $accounts = $data['accountSummaries'] ?? array();
            $props    = 0;
            foreach ( $accounts as $account ) {
                $props += count( $account['propertySummaries'] ?? array() );
            }
            $a_count = count( $accounts );
            self::write_ga_properties_cache( $data );
            \wp_send_json_success( array(
                'message' => "Connected. Found {$a_count} " . ( 1 === $a_count ? 'account' : 'accounts' )
                             . ", {$props} " . ( 1 === $props ? 'property' : 'properties' ) . '.',
            ) );
        } catch ( \RuntimeException $e ) {
            \wp_send_json_error( array( 'message' => $e->getMessage() ) );
        }
    }
}
