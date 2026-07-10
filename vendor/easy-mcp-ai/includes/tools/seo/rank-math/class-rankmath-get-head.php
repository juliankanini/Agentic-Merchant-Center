<?php




namespace Easy_MCP_AI\Tools\SEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Easy_MCP_AI\Tools\Base_Tool;

class Rankmath_Get_Head extends Base_Tool {

	public function get_name() {
		return 'wp_rm_get_head';
	}

	public function get_description() {
		return 'Gets the rendered SEO head HTML for any URL via the Rank Math REST endpoint. Requires Headless CMS Support to be enabled in Rank Math → General Settings → Others → Headless CMS Support.';
	}

	public function get_category() {
		return 'rank-math';
	}

	public function get_required_capability() {
		return 'edit_posts';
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
				'url' => array(
					'type'        => 'string',
					'description' => 'The URL to get SEO head data for.',
				),
			),
			'required'   => array( 'url' ),
		);
	}

	public function execute( array $arguments ) {
		if ( ! function_exists( 'rank_math' ) ) {
			return array( 'error' => 'Rank Math SEO is not active on this site. Please install and activate Rank Math SEO to use this tool.' );
		}

		$this->validate_required( $arguments, array( 'url' ) );

		if ( class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'get_settings' ) ) {
			$headless = \RankMath\Helper::get_settings( 'general.headless_support' );
			if ( empty( $headless ) ) {
				return array( 'error' => 'Rank Math Headless CMS Support is not enabled. Go to Rank Math → General Settings → Others → Headless CMS Support and enable it.' );
			}
		}

		$params = array( 'url' => esc_url_raw( $arguments['url'] ) );

		return $this->rest_request( 'GET', '/rankmath/v1/getHead', $params );
	}
}
