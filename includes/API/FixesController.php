<?php
/**
 * REST controller for search fixes.
 *
 * @package VPLens
 */

namespace VPLens\API;

use VPLens\Core\Constants;
use VPLens\Fixes\FixRepository;
use VPLens\Fixes\FixService;
use VPLens\Fixes\FixSuggester;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Lets administrators suggest, save and remove search fixes.
 */
final class FixesController {
	private FixRepository $repository;
	private FixSuggester $suggester;

	/**
	 * Constructor.
	 *
	 * @param FixRepository $repository Fix storage.
	 * @param FixSuggester  $suggester  Suggestions.
	 */
	public function __construct( FixRepository $repository, FixSuggester $suggester ) {
		$this->repository = $repository;
		$this->suggester  = $suggester;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register_hooks(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$term = array(
			'type'              => 'string',
			'required'          => true,
			'sanitize_callback' => 'sanitize_text_field',
		);

		register_rest_route(
			'vplens/v1',
			'/fixes',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( $this, 'permissions_check' ),
					'callback'            => array( $this, 'save_fix' ),
					'args'                => array(
						'term'        => $term,
						'type'        => array(
							'type'     => 'string',
							'required' => true,
							'enum'     => array( FixRepository::TYPE_POST, FixRepository::TYPE_TERM, FixRepository::TYPE_SEARCH ),
						),
						'target_id'   => array(
							'type'    => 'integer',
							'default' => 0,
							'minimum' => 0,
						),
						'replacement' => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'permission_callback' => array( $this, 'permissions_check' ),
					'callback'            => array( $this, 'delete_fix' ),
					'args'                => array( 'term' => $term ),
				),
			)
		);

		register_rest_route(
			'vplens/v1',
			'/fixes/suggestions',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'permission_callback' => array( $this, 'permissions_check' ),
				'callback'            => array( $this, 'get_suggestions' ),
				'args'                => array( 'term' => $term ),
			)
		);
	}

	/**
	 * Permission check for admin-only access.
	 *
	 * @return bool
	 */
	public function permissions_check(): bool {
		return current_user_can( Constants::CAPABILITY );
	}

	/**
	 * Suggest fixes for a term.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function get_suggestions( WP_REST_Request $request ): WP_REST_Response {
		$term = (string) $request['term'];

		return new WP_REST_Response(
			array(
				'targets'  => $this->suggester->targets( $term ),
				'searches' => $this->suggester->searches( $term ),
			)
		);
	}

	/**
	 * Save a fix.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_fix( WP_REST_Request $request ) {
		$fix = array(
			'type'        => (string) $request['type'],
			'target_id'   => (int) $request['target_id'],
			'replacement' => FixRepository::key( (string) $request['replacement'] ),
		);

		if ( FixRepository::TYPE_SEARCH !== $fix['type'] && $fix['target_id'] > 0 && null === FixService::describe( $fix ) ) {
			return new WP_Error( 'vplens_fix_target', __( 'That page is not public, so visitors cannot be sent there.', 'search-analytics-insights' ), array( 'status' => 400 ) );
		}

		$saved = $this->repository->save( (string) $request['term'], $fix['type'], $fix['target_id'], $fix['replacement'] );

		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		return new WP_REST_Response( FixService::describe( $fix ) );
	}

	/**
	 * Remove a fix.
	 *
	 * @param WP_REST_Request $request Request.
	 *
	 * @return WP_REST_Response
	 */
	public function delete_fix( WP_REST_Request $request ): WP_REST_Response {
		return new WP_REST_Response( array( 'deleted' => $this->repository->delete( (string) $request['term'] ) ) );
	}
}
