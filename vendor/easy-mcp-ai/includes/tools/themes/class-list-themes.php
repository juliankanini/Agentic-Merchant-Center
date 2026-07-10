<?php
namespace Easy_MCP_AI\Tools\Themes;

use Easy_MCP_AI\Tools\Base_Tool;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class List_Themes extends Base_Tool {

    public function get_name() {
        return 'wp_list_themes';
    }

    public function get_description() {
        return 'List all installed WordPress themes.';
    }

    public function get_category() {
        return 'themes';
    }

    public function get_required_capability() {
        return 'switch_themes';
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
            'properties' => new \stdClass(),
        );
    }

    public function execute( array $arguments ) {
        $data   = $this->rest_request( 'GET', '/wp/v2/themes' );
        $themes = array();

        foreach ( $data as $theme ) {
            $themes[] = array(
                'stylesheet' => isset( $theme['stylesheet'] ) ? $theme['stylesheet'] : '',
                'name'       => isset( $theme['name']['rendered'] ) ? wp_strip_all_tags( $theme['name']['rendered'] ) : '',
                'version'    => isset( $theme['version'] ) ? $theme['version'] : '',
                'status'     => isset( $theme['status'] ) ? $theme['status'] : '',
                'author'     => isset( $theme['author']['rendered'] ) ? wp_strip_all_tags( $theme['author']['rendered'] ) : '',
            );
        }

        return array( 'themes' => $themes, 'total' => count( $themes ) );
    }
}
