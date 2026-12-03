<?php
/**
 * MediaShield outcomes as WordPress abilities (1.4.5, Basecamp 10565224174).
 *
 * @package MediaShield\REST
 */

namespace MediaShield\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * One registry for Free and Pro. Each ability is one REST route, run in
 * process: the route's own permission check, validation and sanitizing
 * apply unchanged, and its input schema is the route's own arguments.
 * Pro adds its rows through the `mediashield_abilities` filter, so its
 * abilities exist only while Pro (and the route) is active.
 */
final class Abilities {

	/** JSON Schema keys a route argument may carry into an ability input schema. */
	private const SCHEMA_KEYS = array( 'type', 'description', 'enum', 'default', 'minimum', 'maximum', 'minLength', 'maxLength', 'items', 'maxItems', 'properties', 'format', 'pattern', 'required' );

	/**
	 * Hook into the Abilities API (WordPress 6.9+); nothing happens on older cores.
	 */
	public static function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * Three groups: what a member watches, the owner's library, the owner's reports.
	 */
	public static function register_categories(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		$categories = array(
			'mediashield-viewing'   => array( __( 'Watch history', 'mediashield' ), __( 'What a member watched and where to resume.', 'mediashield' ) ),
			'mediashield-library'   => array( __( 'Video library', 'mediashield' ), __( 'Add, protect, tag and organise protected videos and playlists.', 'mediashield' ) ),
			'mediashield-analytics' => array( __( 'Video analytics', 'mediashield' ), __( 'Who watches what, how far, and any suspicious activity.', 'mediashield' ) ),
		);
		foreach ( $categories as $slug => $text ) {
			wp_register_ability_category(
				$slug,
				array(
					'label'       => $text[0],
					'description' => $text[1],
				)
			);
		}
	}

	/**
	 * The outcomes. name => [ method, full route, category, label, description, extra ].
	 * extra: 'destructive' => true for anything that deletes, revokes or removes;
	 * 'fixed' => input the ability always sends (it is not asked of the caller).
	 *
	 * @return array<string, array{0:string,1:string,2:string,3:string,4:string,5?:array}>
	 */
	public static function definitions(): array {
		$ns   = '/mediashield/v1';
		$rows = array(
			// Member.
			'mediashield/list-my-videos'        => array( 'GET', $ns . '/analytics/my-videos', 'mediashield-viewing', __( 'List my videos', 'mediashield' ), __( 'Videos the current member has watched, how far, and where to resume.', 'mediashield' ) ),

			// Library (editors; each route checks the video or playlist itself).
			'mediashield/list-videos'           => array( 'GET', '/wp/v2/mediashield-videos', 'mediashield-library', __( 'List videos', 'mediashield' ), __( 'Videos in the library, searchable, one page at a time.', 'mediashield' ) ),
			'mediashield/count-videos'          => array( 'GET', $ns . '/videos/counts', 'mediashield-library', __( 'Count videos', 'mediashield' ), __( 'How many library videos are in each status.', 'mediashield' ) ),
			'mediashield/read-video'            => array( 'GET', $ns . '/videos/(?P<id>\d+)/summary', 'mediashield-library', __( 'Read a video', 'mediashield' ), __( 'Title, platform, length, protection and where the video is shown.', 'mediashield' ) ),
			'mediashield/find-video-usage'      => array( 'GET', $ns . '/videos/(?P<id>\d+)/used-in', 'mediashield-library', __( 'Find where a video is used', 'mediashield' ), __( 'Posts, pages and lessons that show the video.', 'mediashield' ) ),
			'mediashield/add-video'             => array( 'POST', '/wp/v2/mediashield-videos', 'mediashield-library', __( 'Add a video', 'mediashield' ), __( 'Add a video to the library from its link, with its protection settings.', 'mediashield' ) ),
			'mediashield/update-video'          => array( 'POST', '/wp/v2/mediashield-videos/(?P<id>[\d]+)', 'mediashield-library', __( 'Update a video', 'mediashield' ), __( 'Change a video\'s title, protection level, required role or length.', 'mediashield' ) ),
			'mediashield/set-video-protection'  => array( 'POST', $ns . '/videos/bulk', 'mediashield-library', __( 'Set video protection', 'mediashield' ), __( 'Set the protection level of up to 100 videos, or return them to the site default.', 'mediashield' ), array( 'fixed' => array( 'action' => 'protection' ) ) ),
			'mediashield/trash-videos'          => array(
				'POST',
				$ns . '/videos/bulk',
				'mediashield-library',
				__( 'Move videos to the trash', 'mediashield' ),
				__( 'Move up to 100 videos to the trash. They stop playing wherever they are placed.', 'mediashield' ),
				array(
					'fixed'       => array( 'action' => 'trash' ),
					'destructive' => true,
				),
			),
			'mediashield/restore-videos'        => array( 'POST', $ns . '/videos/bulk', 'mediashield-library', __( 'Restore videos from the trash', 'mediashield' ), __( 'Bring up to 100 trashed videos back.', 'mediashield' ), array( 'fixed' => array( 'action' => 'restore' ) ) ),
			'mediashield/list-tags'             => array( 'GET', $ns . '/tags', 'mediashield-library', __( 'List video tags', 'mediashield' ), __( 'Tags used to organise the library.', 'mediashield' ) ),
			'mediashield/create-tag'            => array( 'POST', $ns . '/tags', 'mediashield-library', __( 'Create a video tag', 'mediashield' ), __( 'Add a tag for organising videos.', 'mediashield' ) ),
			'mediashield/delete-tag'            => array( 'DELETE', $ns . '/tags/(?P<id>\d+)', 'mediashield-library', __( 'Delete a video tag', 'mediashield' ), __( 'Delete a tag and take it off every video.', 'mediashield' ) ),
			'mediashield/tag-video'             => array( 'POST', $ns . '/videos/(?P<video_id>\d+)/tags', 'mediashield-library', __( 'Tag a video', 'mediashield' ), __( 'Put tags on a video.', 'mediashield' ) ),
			'mediashield/untag-video'           => array( 'DELETE', $ns . '/videos/(?P<video_id>\d+)/tags/(?P<tag_id>\d+)', 'mediashield-library', __( 'Remove a tag from a video', 'mediashield' ), __( 'Take one tag off a video.', 'mediashield' ) ),
			'mediashield/list-playlists'        => array( 'GET', '/wp/v2/mediashield-playlists', 'mediashield-library', __( 'List playlists', 'mediashield' ), __( 'Video playlists, one page at a time.', 'mediashield' ) ),
			'mediashield/list-playlist-videos'  => array( 'GET', $ns . '/playlists/(?P<playlist_id>\d+)/items', 'mediashield-library', __( 'List a playlist\'s videos', 'mediashield' ), __( 'The videos in a playlist, in order.', 'mediashield' ) ),
			'mediashield/add-playlist-video'    => array( 'POST', $ns . '/playlists/(?P<playlist_id>\d+)/items', 'mediashield-library', __( 'Add a video to a playlist', 'mediashield' ), __( 'Add a library video to a playlist.', 'mediashield' ) ),
			'mediashield/remove-playlist-video' => array( 'DELETE', $ns . '/playlists/(?P<playlist_id>\d+)/items/(?P<item_id>\d+)', 'mediashield-library', __( 'Remove a video from a playlist', 'mediashield' ), __( 'Take a video out of a playlist. The video stays in the library.', 'mediashield' ) ),
			'mediashield/reorder-playlist'      => array( 'POST', $ns . '/playlists/(?P<playlist_id>\d+)/items/reorder', 'mediashield-library', __( 'Reorder a playlist', 'mediashield' ), __( 'Set the order of a playlist\'s videos.', 'mediashield' ) ),
			'mediashield/read-settings'         => array( 'GET', $ns . '/settings', 'mediashield-library', __( 'Read MediaShield settings', 'mediashield' ), __( 'Default protection, watermark, sessions and lesson completion settings.', 'mediashield' ) ),
			'mediashield/update-settings'       => array( 'PUT', $ns . '/settings', 'mediashield-library', __( 'Update MediaShield settings', 'mediashield' ), __( 'Change default protection, watermark, sessions or lesson completion settings.', 'mediashield' ) ),

			// Reports (administrators).
			'mediashield/read-analytics'        => array( 'GET', $ns . '/analytics/overview', 'mediashield-analytics', __( 'Read video analytics', 'mediashield' ), __( 'Views, watch time and completions across the site for a period.', 'mediashield' ) ),
			'mediashield/read-video-stats'      => array( 'GET', $ns . '/videos/(?P<id>\d+)/stats', 'mediashield-analytics', __( 'Read a video\'s stats', 'mediashield' ), __( 'Views, watch time and completion for one video.', 'mediashield' ) ),
			'mediashield/list-viewers'          => array( 'GET', $ns . '/analytics/users', 'mediashield-analytics', __( 'List viewers', 'mediashield' ), __( 'Members who watched videos, with their totals, one page at a time.', 'mediashield' ) ),
			'mediashield/read-viewer'           => array( 'GET', $ns . '/analytics/users/(?P<user_id>\d+)', 'mediashield-analytics', __( 'Read a viewer\'s history', 'mediashield' ), __( 'What one member watched and how far.', 'mediashield' ) ),
			'mediashield/read-milestones'       => array( 'GET', $ns . '/analytics/milestones', 'mediashield-analytics', __( 'Read watch milestones', 'mediashield' ), __( 'How many viewers reached 25, 50, 75 and 100 percent.', 'mediashield' ) ),
			'mediashield/end-member-sessions'   => array( 'POST', $ns . '/session/revoke-user', 'mediashield-analytics', __( 'End a member\'s playback sessions', 'mediashield' ), __( 'Stop every video a member is watching now, for example on a shared account.', 'mediashield' ), array( 'destructive' => true ) ),
		);

		/**
		 * Add abilities that run a MediaShield route (MediaShield Pro adds its own here).
		 *
		 * @param array $rows name => [ method, full route, category, label, description, extra ].
		 */
		return (array) apply_filters( 'mediashield_abilities', $rows );
	}

	/**
	 * Register every ability whose route is live.
	 */
	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		// shortcut: routes come from the REST server; if another plugin first reads the
		// abilities registry inside rest_api_init, these abilities miss that one request.
		$routes = rest_get_server()->get_routes();

		foreach ( self::definitions() as $name => $def ) {
			list( $method, $route, $category, $label, $description ) = $def;
			$extra   = (array) ( $def[5] ?? array() );
			$handler = self::handler( $routes[ $route ] ?? array(), $method );
			if ( null === $handler ) {
				continue; // No route (feature or plugin off): no ability.
			}
			$readonly = 'GET' === $method;

			wp_register_ability(
				$name,
				array(
					'label'               => $label,
					'description'         => $description,
					'category'            => $category,
					'input_schema'        => self::input_schema( $route, (array) ( $handler['args'] ?? array() ), (array) ( $extra['fixed'] ?? array() ), ! $readonly && 'DELETE' !== $method ),
					// No type: some routes answer a plain true or a number.
					'output_schema'       => array(
						'description' => __( 'The same response body the matching REST route returns.', 'mediashield' ),
					),
					'execute_callback'    => static fn( $input = array() ) => self::run( $def, (array) $input ),
					'permission_callback' => static fn( $input = array() ) => self::permitted( $def, (array) $input ),
					'meta'                => array(
						'annotations'  => array(
							'readonly'    => $readonly,
							'destructive' => 'DELETE' === $method || ! empty( $extra['destructive'] ),
							'idempotent'  => $readonly || 'DELETE' === $method || 'PUT' === $method,
						),
						'show_in_rest' => true,
					),
				)
			);
		}
	}

	/**
	 * The endpoint of a route that answers one method.
	 *
	 * @param array  $endpoints Route endpoints from WP_REST_Server::get_routes().
	 * @param string $method    HTTP method.
	 * @return array|null
	 */
	private static function handler( array $endpoints, string $method ): ?array {
		foreach ( $endpoints as $endpoint ) {
			if ( ! empty( $endpoint['methods'][ $method ] ) ) {
				return $endpoint;
			}
		}
		return null;
	}

	/**
	 * Input schema: the route's path placeholders plus its own arguments, minus fixed input.
	 *
	 * @param string $route Full route pattern.
	 * @param array  $args  The endpoint's registered args.
	 * @param array  $fixed Input the ability always sends.
	 * @param bool   $write The route writes (POST/PUT/PATCH).
	 */
	public static function input_schema( string $route, array $args, array $fixed = array(), bool $write = false ): array {
		$properties = array();
		preg_match_all( '/\(\?P<([a-z_]+)>([^)]+)\)/', $route, $m, PREG_SET_ORDER );
		foreach ( $m as $placeholder ) {
			$properties[ $placeholder[1] ] = array(
				'type'     => str_contains( $placeholder[2], '\d' ) ? 'integer' : 'string',
				'required' => true,
			);
		}
		foreach ( $args as $key => $arg ) {
			if ( ! isset( $properties[ $key ] ) && ! isset( $fixed[ $key ] ) && is_array( $arg ) ) {
				$properties[ $key ] = array_intersect_key( $arg, array_flip( self::SCHEMA_KEYS ) );
				if ( array_key_exists( 'validate_callback', $arg ) && null === $arg['validate_callback'] ) {
					// The route takes any shape here (core's title and content take a string or { raw }).
					unset( $properties[ $key ]['type'], $properties[ $key ]['properties'] );
				}
			}
		}
		$schema = array(
			'type'                 => 'object',
			// A write route that declares no args reads its whole JSON body itself (settings,
			// milestone actions) and validates it there, so its fields pass through.
			'additionalProperties' => $write && ! $args,
		);
		if ( $properties ) {
			$schema['properties'] = $properties;
		}
		if ( ! array_filter( array_column( $properties, 'required' ) ) ) {
			// Core uses this when a caller sends no input (a plain GET .../run); without it the call is refused.
			$schema['default'] = array();
		}
		return $schema;
	}

	/**
	 * Build the REST request an ability stands for.
	 *
	 * @param array $def   Definition row.
	 * @param array $input Ability input.
	 */
	private static function request( array $def, array $input ): WP_REST_Request {
		list( $method, $route ) = $def;
		$input                  = (array) ( $def[5]['fixed'] ?? array() ) + $input;
		$path                   = preg_replace_callback(
			'/\(\?P<([a-z_]+)>[^)]+\)/',
			static function ( array $m ) use ( &$input ): string {
				$value = (string) ( $input[ $m[1] ] ?? '' );
				unset( $input[ $m[1] ] );
				return rawurlencode( $value );
			},
			$route
		);
		$request                = new WP_REST_Request( $method, $path );
		if ( 'GET' === $method || 'DELETE' === $method ) {
			$request->set_query_params( $input );
		} else {
			// A JSON body, as the admin app sends it: get_param() and get_json_params() both read it.
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( (object) $input ) );
		}
		preg_match( '@^' . $route . '$@i', $path, $params );
		$request->set_url_params( array_filter( $params, 'is_string', ARRAY_FILTER_USE_KEY ) );
		return $request;
	}

	/**
	 * Same answer as the matching REST route's permission check.
	 *
	 * @param array $def   Definition row.
	 * @param array $input Ability input.
	 * @return bool|WP_Error
	 */
	public static function permitted( array $def, array $input ) {
		$handler = self::handler( rest_get_server()->get_routes()[ $def[1] ] ?? array(), $def[0] );
		if ( null === $handler ) {
			return new WP_Error( 'mediashield_ability_unavailable', __( 'This feature is not available on this site.', 'mediashield' ), array( 'status' => 404 ) );
		}
		if ( empty( $handler['permission_callback'] ) ) {
			return true;
		}
		return call_user_func( $handler['permission_callback'], self::request( $def, $input ) );
	}

	/**
	 * Run the ability: dispatch the route in process and return its body.
	 *
	 * @param array $def   Definition row.
	 * @param array $input Ability input.
	 * @return mixed|WP_Error
	 */
	public static function run( array $def, array $input ) {
		$response = rest_do_request( self::request( $def, $input ) );
		return $response->is_error() ? self::response_error( $response ) : $response->get_data();
	}

	/**
	 * The route's own error: its status, code and message (core's as_error() needs every key).
	 *
	 * @param WP_REST_Response $response Error response.
	 */
	public static function response_error( WP_REST_Response $response ): WP_Error {
		$data   = (array) $response->get_data();
		$status = $response->get_status();
		return new WP_Error(
			(string) ( $data['code'] ?? 'mediashield_error' ),
			(string) ( $data['message'] ?? get_status_header_desc( $status ) ),
			array( 'status' => $status )
		);
	}
}
