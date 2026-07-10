<?php
namespace Easy_MCP_AI\Tools\Events_Calendar;

use Easy_MCP_AI\Tools\Base_Tool;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class List_Venues extends Base_Tool {

    public function get_name() {
        return 'wp_tec_list_venues';
    }

    public function get_description() {
        return 'Lists all venues in The Events Calendar with their name, address, city, state, country, and coordinates.';
    }

    public function get_category() {
        return 'events-calendar';
    }

    public function get_required_capability() {
        return 'edit_tribe_events';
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
                    'type'        => 'integer',
                    'description' => 'Number of venues per page.',
                    'default'     => 20,
                ),
                'page'     => array(
                    'type'        => 'integer',
                    'description' => 'Page number.',
                    'default'     => 1,
                ),
                'search'   => array(
                    'type'        => 'string',
                    'description' => 'Search term to filter venues.',
                ),
            ),
            'required'   => array(),
        );
    }

    public function execute( array $arguments ) {
        if ( ! class_exists( 'Tribe__Events__Main' ) ) {
            return array( 'error' => 'The Events Calendar is not active on this site. Please install and activate The Events Calendar plugin.' );
        }

        $params = array(
            'per_page' => isset( $arguments['per_page'] ) ? absint( $arguments['per_page'] ) : 20,
            'page'     => isset( $arguments['page'] ) ? absint( $arguments['page'] ) : 1,
        );

        if ( isset( $arguments['search'] ) ) {
            $params['search'] = sanitize_text_field( $arguments['search'] );
        }

        $data   = $this->rest_request( 'GET', '/tribe/events/v1/venues', $params );
        $venues = $data['venues'] ?? $data;

        if ( ! is_array( $venues ) ) {
            return array( 'venues' => array(), 'total' => 0 );
        }

        $result = array_map( function( $v ) {
            return array(
                'id'           => $v['id'] ?? null,
                'venue'        => $v['venue'] ?? null,
                'address'      => $v['address'] ?? null,
                'city'         => $v['city'] ?? null,
                'state'        => $v['stateprovince'] ?? ( $v['state'] ?? null ),
                'province'     => $v['province'] ?? null,
                'zip'          => $v['zip'] ?? null,
                'country'      => $v['country'] ?? null,
                'phone'        => $v['phone'] ?? null,
                'website'      => $v['website'] ?? null,
                'show_map'     => $v['show_map'] ?? null,
                'show_map_link' => $v['show_map_link'] ?? null,
                'geo_lat'      => $v['geo_lat'] ?? null,
                'geo_lng'      => $v['geo_lng'] ?? null,
                'permalink'    => $v['url'] ?? null,
            );
        }, $venues );

        return array(
            'venues' => $result,
            'total'  => $data['total'] ?? count( $result ),
        );
    }
}
