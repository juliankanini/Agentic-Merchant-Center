<?php
namespace Easy_MCP_AI\Tools\BuddyPress;

use Easy_MCP_AI\Tools\Base_Tool;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class List_Message_Threads extends Base_Tool {

    public function get_name() {
        return 'wp_bp_list_message_threads';
    }

    public function get_description() {
        return 'Lists private message threads. Requires the Messages component to be enabled in BuddyPress settings.';
    }

    public function get_category() {
        return 'buddypress';
    }

    public function get_required_capability() {
        return 'read';
    }

    public function get_annotations() {
        return array(
            'title'           => $this->get_description(),
            'readOnlyHint'    => true,
            'destructiveHint' => false,
            'openWorldHint'   => false,
        );
    }

    public function get_input_schema() {
        return array(
            'type'       => 'object',
            'properties' => array(
                'per_page' => array(
                    'type'    => 'integer',
                    'default' => 20,
                ),
                'page'     => array(
                    'type'    => 'integer',
                    'default' => 1,
                ),
                'box'      => array(
                    'type'    => 'string',
                    'enum'    => array( 'inbox', 'sentbox', 'starred' ),
                    'default' => 'inbox',
                ),
            ),
            'required'   => array(),
        );
    }

    public function execute( array $arguments ) {
        if ( ! class_exists( 'BuddyPress' ) ) {
            return array( 'error' => 'BuddyPress is not active on this site. Please install and activate BuddyPress to use this tool.' );
        }

        if ( function_exists( 'bp_is_active' ) && ! bp_is_active( 'messages' ) ) {
            return array( 'error' => 'The BuddyPress Messages component is not enabled. Go to Settings → BuddyPress → Components and enable Private Messaging.' );
        }

        $current_user_id = get_current_user_id();
        if ( ! $current_user_id ) {
            return array( 'error' => 'Authentication required to list message threads.' );
        }

        $page   = isset( $arguments['page'] ) ? absint( $arguments['page'] ) : 1;
        $params = array(
            'per_page' => isset( $arguments['per_page'] ) ? absint( $arguments['per_page'] ) : 20,
            'page'     => $page,
            'box'      => isset( $arguments['box'] ) ? sanitize_text_field( $arguments['box'] ) : 'inbox',
            'user_id'  => $current_user_id,
        );

        $data = $this->rest_request( 'GET', '/buddypress/v1/messages', $params );

        return array(
            'threads' => $data,
            'page'    => $page,
        );
    }
}
