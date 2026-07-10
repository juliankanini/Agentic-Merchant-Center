<?php
namespace Easy_MCP_AI\Tools\Events_Calendar;

use Easy_MCP_AI\Tools\Base_Tool;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Create_Organizer extends Base_Tool {

    public function get_name() {
        return 'wp_tec_create_organizer';
    }

    public function get_description() {
        return 'Creates a new organizer in The Events Calendar. Required: organizer (organizer name). Optional: email, url, phone.';
    }

    public function get_category() {
        return 'events-calendar';
    }

    public function get_required_capability() {
        return 'edit_tribe_organizers';
    }

    public function get_annotations() {
        return array(
            'title'           => $this->get_description(),
            'readOnlyHint'    => false,
            'destructiveHint' => false,
            'openWorldHint'   => false,
        );
    }

    public function get_input_schema() {
        return array(
            'type'       => 'object',
            'properties' => array(
                'organizer' => array(
                    'type'        => 'string',
                    'description' => 'The organizer name.',
                ),
                'email'     => array(
                    'type'        => 'string',
                    'description' => 'Email address of the organizer.',
                ),
                'url'   => array(
                    'type'        => 'string',
                    'description' => 'Website URL of the organizer.',
                ),
                'phone'     => array(
                    'type'        => 'string',
                    'description' => 'Phone number of the organizer.',
                ),
            ),
            'required'   => array( 'organizer' ),
        );
    }

    public function execute( array $arguments ) {
        if ( ! class_exists( 'Tribe__Events__Main' ) ) {
            return array( 'error' => 'The Events Calendar is not active on this site. Please install and activate The Events Calendar plugin.' );
        }

        $this->validate_required( $arguments, array( 'organizer' ) );

        $params = array(
            'organizer' => sanitize_text_field( $arguments['organizer'] ),
        );

        if ( isset( $arguments['email'] ) ) {
            $params['email'] = sanitize_text_field( $arguments['email'] );
        }
        if ( isset( $arguments['url'] ) ) {
            $params['website'] = sanitize_text_field( $arguments['url'] );
        }
        if ( isset( $arguments['phone'] ) ) {
            $params['phone'] = sanitize_text_field( $arguments['phone'] );
        }

        $data = $this->rest_request( 'POST', '/tribe/events/v1/organizers', $params );

        return array(
            'id'        => $data['id'],
            'organizer' => $data['organizer'],
            'website'   => $data['website'] ?? null,
        );
    }
}
