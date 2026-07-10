<?php
namespace Easy_MCP_AI\Tools\BuddyPress;

use Easy_MCP_AI\Tools\Base_Tool;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class List_Group_Members extends Base_Tool {

    public function get_name() {
        return 'wp_bp_list_group_members';
    }

    public function get_description() {
        return 'Lists members of a BuddyPress group. Requires the Groups component to be enabled.';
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
                'group_id' => array(
                    'type'        => 'integer',
                    'description' => 'The BuddyPress group ID whose members to list.',
                ),
                'per_page' => array(
                    'type'    => 'integer',
                    'default' => 20,
                ),
                'page'     => array(
                    'type'    => 'integer',
                    'default' => 1,
                ),
            ),
            'required'   => array( 'group_id' ),
        );
    }

    public function execute( array $arguments ) {
        if ( ! class_exists( 'BuddyPress' ) ) {
            return array( 'error' => 'BuddyPress is not active on this site. Please install and activate BuddyPress to use this tool.' );
        }

        if ( function_exists( 'bp_is_active' ) && ! bp_is_active( 'groups' ) ) {
            return array( 'error' => 'The BuddyPress Groups component is not enabled. Go to Settings → BuddyPress → Components and enable it.' );
        }

        $group_id = $this->parse_required_id( $arguments['group_id'] ?? null, 'group_id' );
        $page     = isset( $arguments['page'] ) ? absint( $arguments['page'] ) : 1;
        $params   = array(
            'per_page' => isset( $arguments['per_page'] ) ? absint( $arguments['per_page'] ) : 20,
            'page'     => $page,
        );

        $params['roles'] = 'member,admin,mod';

        $data = $this->rest_request( 'GET', '/buddypress/v1/groups/' . $group_id . '/members', $params );

        return array(
            'members'  => $data,
            'group_id' => $group_id,
            'page'     => $page,
        );
    }
}
