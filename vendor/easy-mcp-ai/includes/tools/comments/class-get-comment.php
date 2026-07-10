<?php
namespace Easy_MCP_AI\Tools\Comments;

use Easy_MCP_AI\Tools\Base_Tool;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class Get_Comment extends Base_Tool {

    public function get_name() {
        return 'wp_get_comment';
    }

    public function get_description() {
        return 'Gets a single WordPress comment by its ID with full details including raw content.';
    }

    public function get_category() {
        return 'comments';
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
                'comment_id' => array(
                    'type'        => 'integer',
                    'description' => 'The ID of the comment to retrieve.',
                ),
            ),
            'required'   => array( 'comment_id' ),
        );
    }

    public function execute( array $arguments ) {
        $this->validate_required( $arguments, array( 'comment_id' ) );

        $comment_id = $this->parse_required_id( $arguments['comment_id'], 'comment_id' );
        $data       = $this->rest_request( 'GET', '/wp/v2/comments/' . $comment_id, array( 'context' => 'edit' ) );

        return array(
            'id'           => $data['id'],
            'post'         => $data['post'],
            'author_name'  => $data['author_name'],
            'author_email' => $data['author_email'],
            'content'      => $data['content']['raw'],
            'status'       => $data['status'],
            'date'         => $data['date'],
            'parent'       => $data['parent'],
            'link'         => $data['link'],
        );
    }
}
