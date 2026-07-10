<?php
namespace Easy_MCP_AI\Tools\Comments;

use Easy_MCP_AI\Tools\Base_Tool;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class List_Comments extends Base_Tool {

    public function get_name() {
        return 'wp_list_comments';
    }

    public function get_description() {
        return 'Lists WordPress comments with optional filtering by post, status, pagination, and search.';
    }

    public function get_category() {
        return 'comments';
    }

    public function get_required_capability() {
        
        
        return 'moderate_comments';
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
                'post_id'  => array(
                    'type'        => 'integer',
                    'description' => 'Filter comments by post ID.',
                ),
                'status'   => array(
                    'type'        => 'string',
                    'description' => 'Filter comments by status.',
                    'enum'        => array( 'approve', 'hold', 'spam', 'trash', 'all' ),
                ),
                'per_page' => array(
                    'type'        => 'integer',
                    'description' => 'Number of comments per page (1-100).',
                    'default'     => 10,
                ),
                'page'     => array(
                    'type'        => 'integer',
                    'description' => 'Page number for pagination.',
                    'default'     => 1,
                ),
                'search'   => array(
                    'type'        => 'string',
                    'description' => 'Search query to filter comments.',
                ),
            ),
        );
    }

    public function execute( array $arguments ) {
        $params = array(
            'context' => 'edit',
        );

        if ( isset( $arguments['post_id'] ) ) {
            $params['post'] = absint( $arguments['post_id'] );
        }

        if ( ! empty( $arguments['status'] ) ) {
            $params['status'] = $arguments['status'];
        }

        $params['per_page'] = isset( $arguments['per_page'] ) ? absint( $arguments['per_page'] ) : 10;
        $params['page']     = isset( $arguments['page'] ) ? absint( $arguments['page'] ) : 1;

        if ( ! empty( $arguments['search'] ) ) {
            $params['search'] = sanitize_text_field( $arguments['search'] );
        }

        $request = new \WP_REST_Request( 'GET', '/wp/v2/comments' );
        foreach ( $params as $key => $value ) {
            $request->set_param( $key, $value );
        }

        $response = rest_do_request( $request );

        if ( $response->is_error() ) {
            $error = $response->as_error();
            throw new \RuntimeException( $error->get_error_message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
        }

        $comments = $response->get_data();
        $headers  = $response->get_headers();
        $total    = isset( $headers['X-WP-Total'] ) ? (int) $headers['X-WP-Total'] : count( $comments );

        $result = array();
        foreach ( $comments as $comment ) {
            $result[] = array(
                'id'           => $comment['id'],
                'post'         => $comment['post'],
                'author_name'  => $comment['author_name'],
                'author_email' => $comment['author_email'],
                'content'      => wp_strip_all_tags( $comment['content']['rendered'] ),
                'status'       => $comment['status'],
                'date'         => $comment['date'],
                'parent'       => $comment['parent'],
            );
        }

        return array(
            'comments' => $result,
            'total'    => (int) $total,
            'page'     => $params['page'],
        );
    }
}
