<?php
namespace Easy_MCP_AI\Tools\BuddyPress;

use Easy_MCP_AI\Tools\Base_Tool;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Get_Message_Thread extends Base_Tool {

    public function get_name() {
        return 'wp_bp_get_message_thread';
    }

    public function get_description() {
        return 'Gets a single BuddyPress private message thread with all replies. Requires the Messages component to be enabled.';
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
                'id' => array(
                    'type' => 'integer',
                ),
            ),
            'required'   => array( 'id' ),
        );
    }

    public function execute( array $arguments ) {
        if ( ! class_exists( 'BuddyPress' ) ) {
            return array( 'error' => 'BuddyPress is not active on this site. Please install and activate BuddyPress to use this tool.' );
        }

        if ( function_exists( 'bp_is_active' ) && ! bp_is_active( 'messages' ) ) {
            return array( 'error' => 'The BuddyPress Messages component is not enabled. Go to Settings → BuddyPress → Components and enable it.' );
        }

        $id   = $this->parse_required_id( $arguments['id'] ?? null, 'id' );
        $data = $this->rest_request( 'GET', '/buddypress/v1/messages/' . $id );

        return $data;
    }
}
