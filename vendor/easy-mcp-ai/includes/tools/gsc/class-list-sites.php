<?php
namespace Easy_MCP_AI\Tools\GSC;

use Easy_MCP_AI\Tools\Base_Tool;
use Easy_MCP_AI\GSC\GSC_Client;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class List_Sites extends Base_Tool {

    const CACHE_KEY = 'easy_mcp_ai_gsc_sites';
    const CACHE_TTL = 300;

    public function get_name() { return 'wp_gsc_list_sites'; }

    public function get_description() {
        return 'Lists all Google Search Console properties accessible to the configured service account, including each property\'s permission level.';
    }

    public function get_category() { return 'gsc'; }

    public function get_required_capability() { return 'manage_options'; }

    public function get_annotations() {
        return array(
            'title'           => 'List Search Console sites',
            'readOnlyHint'    => true,
            'destructiveHint' => false,
            'openWorldHint'   => true,
        );
    }

    public function get_input_schema() {
        return array(
            'type'       => 'object',
            'properties' => new \stdClass(),
        );
    }

    public function execute( array $arguments ) {
        try {
            
            
            $raw_blob  = \get_option( GSC_Client::OPTION_JSON, '' );
            $cache_key = '';
            if ( '' !== $raw_blob ) {
                $json      = GSC_Client::decrypt( $raw_blob );
                $info      = $json ? json_decode( $json, true ) : null;
                $email     = is_array( $info ) ? ( $info['client_email'] ?? '' ) : '';
                $cache_key = self::CACHE_KEY . '_' . md5( '' !== $email ? $email : $raw_blob );
                $cached    = \get_transient( $cache_key );
                if ( false !== $cached ) {
                    return $cached;
                }
            }
            $data = GSC_Client::get( 'https://www.googleapis.com/webmasters/v3/sites' );
        } catch ( \Exception $e ) {
            return array( 'error' => $e->getMessage() );
        }

        $sites = array();
        foreach ( $data['siteEntry'] ?? array() as $entry ) {
            $sites[] = array(
                'siteUrl'         => $entry['siteUrl'] ?? '',
                'permissionLevel' => $entry['permissionLevel'] ?? '',
            );
        }
        $result = array( 'sites' => $sites, 'count' => count( $sites ) );
        if ( '' !== $cache_key && ! empty( $result['sites'] ) ) {
            \set_transient( $cache_key, $result, self::CACHE_TTL );
        }
        return $result;
    }
}
