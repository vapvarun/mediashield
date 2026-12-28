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

use MediaShield\Core\SettingsCatalog;
use MediaShield\Core\Setup;
use MediaShield\Demo\DemoContent;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * One registry for Free and Pro. Most abilities are one REST route, run in
 * process: the route's own permission check, validation and sanitizing
 * apply unchanged, and its input schema is the route's own arguments. An
 * ability no screen has a route for (setup, demo content) runs a function.
 * Pro adds its rows through the `mediashield_abilities` filter, so its
 * abilities exist only while Pro (and the route) is active.
 */
final class Abilities {

	private const CATEGORY = 'mediashield';

	/** Every ability is for the people who can open the MediaShield screens. */
	private const CAPABILITY = 'manage_options';

	/** JSON Schema keys a route argument may carry into an ability input schema. */
	private const SCHEMA_KEYS = array( 'type', 'description', 'enum', 'default', 'minimum', 'maximum', 'minLength', 'maxLength', 'items', 'maxItems', 'properties', 'format', 'pattern' );

	/**
	 * Hook into the Abilities API (WordPress 6.9+); nothing happens on older cores.
	 */
	public static function register(): void {
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_categories' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register_abilities' ) );
	}

	/**
	 * One category; Pro's abilities use it too.
	 */
	public static function register_categories(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'MediaShield', 'mediashield' ),
				'description' => __( 'Protected videos: the library, its settings, who watches and suspicious activity.', 'mediashield' ),
			)
		);
	}

	/**
	 * The outcomes. name => [ method, full route, label, description, extra ].
	 *
	 * Keys of extra:
	 * is: any of readonly, destructive, idempotent, open_world. What it does, never guessed from the method:
	 *     an overwrite without undo is destructive, a call to a video platform is open_world.
	 * output: properties the answer always has; list: the answer is a list of them.
	 * confirm: the caller must send confirm: true. fixed: input always sent, not asked of the caller.
	 * hide: answer fields that carry a secret.
	 * run: a function ( $input, $dry_run ) in place of a route (method and route are then ''); it answers an
	 *      array or a WP_Error, and has its own input (properties) and required (names).
	 *
	 * @return array<string, array{0:string,1:string,2:string,3:string,4:array}>
	 */
	public static function definitions(): array {
		$ns   = '/mediashield/v1';
		$rows = self::site_rows() + array(
			// Library.
			'mediashield/list-videos'           => array(
				'GET',
				'/wp/v2/mediashield-videos',
				__( 'List videos', 'mediashield' ),
				__( 'Videos in the library, searchable, one page at a time.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'id', 'integer' ) + self::props( 'slug status link' ) + self::props( 'title', 'object' ),
					'list'   => true,
				),
			),
			'mediashield/count-videos'          => array(
				'GET',
				$ns . '/videos/counts',
				__( 'Count videos', 'mediashield' ),
				__( 'How many library videos are in each status.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'all ready attention draft no_source unavailable', 'integer' ),
				),
			),
			'mediashield/read-video'            => array(
				'GET',
				$ns . '/videos/(?P<id>\d+)/summary',
				__( 'Read a video', 'mediashield' ),
				__( 'Title, platform, length, protection and where the video is shown.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'id duration', 'integer' ) + self::props( 'title status platform protection protection_label' ) + self::props( 'used_in', 'array' ) + self::props( 'follows_default', 'boolean' ),
				),
			),
			'mediashield/find-video-usage'      => array(
				'GET',
				$ns . '/videos/(?P<id>\d+)/used-in',
				__( 'Find where a video is used', 'mediashield' ),
				__( 'Posts, pages and lessons that show the video.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'places', 'array' ),
				),
			),
			'mediashield/add-video'             => array(
				'POST',
				'/wp/v2/mediashield-videos',
				__( 'Add a video', 'mediashield' ),
				__( 'Add a video to the library from its link, with its protection settings.', 'mediashield' ),
				array(
					'is'     => 'open_world',
					'output' => self::props( 'id', 'integer' ) + self::props( 'status link' ),
				),
			),
			'mediashield/update-video'          => array(
				'POST',
				'/wp/v2/mediashield-videos/(?P<id>[\d]+)',
				__( 'Update a video', 'mediashield' ),
				__( 'Change a video\'s title, protection level, required role or length.', 'mediashield' ),
				array(
					'is'     => 'destructive idempotent',
					'output' => self::props( 'id', 'integer' ) + self::props( 'status link' ),
				),
			),
			'mediashield/set-video-protection'  => array(
				'POST',
				$ns . '/videos/bulk',
				__( 'Set video protection', 'mediashield' ),
				__( 'Set the protection level of up to 100 videos, or return them to the site default.', 'mediashield' ),
				array(
					'is'     => 'destructive idempotent',
					'output' => self::props( 'done skipped', 'array' ),
					'fixed'  => array( 'action' => 'protection' ),
				),
			),
			'mediashield/trash-videos'          => array(
				'POST',
				$ns . '/videos/bulk',
				__( 'Move videos to the trash', 'mediashield' ),
				__( 'Move up to 100 videos to the trash. They stop playing wherever they are placed.', 'mediashield' ),
				array(
					'is'      => 'destructive idempotent',
					'output'  => self::props( 'done skipped', 'array' ),
					'confirm' => true,
					'fixed'   => array( 'action' => 'trash' ),
				),
			),
			'mediashield/restore-videos'        => array(
				'POST',
				$ns . '/videos/bulk',
				__( 'Restore videos from the trash', 'mediashield' ),
				__( 'Bring up to 100 trashed videos back.', 'mediashield' ),
				array(
					'is'     => 'idempotent',
					'output' => self::props( 'done skipped', 'array' ),
					'fixed'  => array( 'action' => 'restore' ),
				),
			),
			'mediashield/delete-videos'         => array(
				'POST',
				$ns . '/videos/bulk',
				__( 'Delete videos for good', 'mediashield' ),
				__( 'Delete up to 100 videos that are in the trash, with their watch history. A video still on YouTube, Vimeo, Bunny or Wistia stays there.', 'mediashield' ),
				array(
					'is'      => 'destructive idempotent',
					'output'  => self::props( 'done skipped', 'array' ),
					'confirm' => true,
					'fixed'   => array( 'action' => 'delete' ),
				),
			),
			'mediashield/list-tags'             => array(
				'GET',
				$ns . '/tags',
				__( 'List video tags', 'mediashield' ),
				__( 'Tags used to organize the library.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'id', 'integer' ) + self::props( 'name slug description' ) + self::props( 'video_count', 'integer' ),
					'list'   => true,
				),
			),
			'mediashield/create-tag'            => array(
				'POST',
				$ns . '/tags',
				__( 'Create a video tag', 'mediashield' ),
				__( 'Add a tag for organizing videos.', 'mediashield' ),
				array(
					'is'     => '',
					'output' => self::props( 'id', 'integer' ) + self::props( 'name slug description' ),
				),
			),
			'mediashield/delete-tag'            => array(
				'DELETE',
				$ns . '/tags/(?P<id>\d+)',
				__( 'Delete a video tag', 'mediashield' ),
				__( 'Delete a tag and take it off every video.', 'mediashield' ),
				array(
					'is'      => 'destructive idempotent',
					'output'  => self::props( 'done', 'boolean' ),
					'confirm' => true,
				),
			),
			'mediashield/tag-video'             => array(
				'POST',
				$ns . '/videos/(?P<video_id>\d+)/tags',
				__( 'Tag a video', 'mediashield' ),
				__( 'Put tags on a video.', 'mediashield' ),
				array(
					'is'     => '',
					'output' => self::props( 'id', 'integer' ) + self::props( 'name slug description' ),
					'list'   => true,
				),
			),
			'mediashield/untag-video'           => array(
				'DELETE',
				$ns . '/videos/(?P<video_id>\d+)/tags/(?P<tag_id>\d+)',
				__( 'Remove a tag from a video', 'mediashield' ),
				__( 'Take one tag off a video.', 'mediashield' ),
				array(
					'is'     => 'destructive idempotent',
					'output' => self::props( 'done', 'boolean' ),
				),
			),
			'mediashield/list-playlists'        => array(
				'GET',
				'/wp/v2/mediashield-playlists',
				__( 'List playlists', 'mediashield' ),
				__( 'Video playlists, one page at a time.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'id ms_item_count', 'integer' ) + self::props( 'slug status link' ) + self::props( 'title', 'object' ),
					'list'   => true,
				),
			),
			'mediashield/create-playlist'       => array(
				'POST',
				'/wp/v2/mediashield-playlists',
				__( 'Create a playlist', 'mediashield' ),
				__( 'Add an empty playlist. It is a draft unless status is "publish"; add videos with add-playlist-video.', 'mediashield' ),
				array(
					'is'     => '',
					'output' => self::props( 'id', 'integer' ) + self::props( 'status link' ),
				),
			),
			'mediashield/list-playlist-videos'  => array(
				'GET',
				$ns . '/playlists/(?P<playlist_id>\d+)/items',
				__( 'List a playlist\'s videos', 'mediashield' ),
				__( 'The videos in a playlist, in order.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'item_id video_id sort_order duration', 'integer' ) + self::props( 'title status platform' ),
					'list'   => true,
				),
			),
			'mediashield/add-playlist-video'    => array(
				'POST',
				$ns . '/playlists/(?P<playlist_id>\d+)/items',
				__( 'Add a video to a playlist', 'mediashield' ),
				__( 'Add a library video to a playlist.', 'mediashield' ),
				array(
					'is'     => '',
					'output' => self::props( 'item_id video_id sort_order', 'integer' ),
				),
			),
			'mediashield/remove-playlist-video' => array(
				'DELETE',
				$ns . '/playlists/(?P<playlist_id>\d+)/items/(?P<item_id>\d+)',
				__( 'Remove a video from a playlist', 'mediashield' ),
				__( 'Take a video out of a playlist. The video stays in the library.', 'mediashield' ),
				array(
					'is'     => 'destructive idempotent',
					'output' => self::props( 'done', 'boolean' ),
				),
			),
			'mediashield/reorder-playlist'      => array(
				'POST',
				$ns . '/playlists/(?P<playlist_id>\d+)/items/reorder',
				__( 'Reorder a playlist', 'mediashield' ),
				__( 'Set the order of a playlist\'s videos.', 'mediashield' ),
				array(
					'is'     => 'destructive idempotent',
					'output' => self::props( 'success', 'boolean' ),
				),
			),
			// Reports.
			'mediashield/read-analytics'        => array(
				'GET',
				$ns . '/analytics/overview',
				__( 'Read video analytics', 'mediashield' ),
				__( 'Views, watch time and completions across the site for a period.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'total_videos total_views total_sessions active_viewers', 'integer' ) + self::props( 'avg_completion', 'number' ) + self::props( 'top_videos', 'array' ),
				),
			),
			'mediashield/read-video-stats'      => array(
				'GET',
				$ns . '/videos/(?P<id>\d+)/stats',
				__( 'Read a video\'s stats', 'mediashield' ),
				__( 'Views, watch time and completion for one video.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'total_sessions unique_viewers total_watch_time', 'integer' ) + self::props( 'avg_completion', 'number' ) + self::props( 'last_watched', array( 'string', 'null' ) ),
				),
			),
			'mediashield/list-viewers'          => array(
				'GET',
				$ns . '/analytics/users',
				__( 'List viewers', 'mediashield' ),
				__( 'Members who watched videos, with their totals, one page at a time.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => array(),
					'list'   => true,
				),
			),
			'mediashield/read-viewer'           => array(
				'GET',
				$ns . '/analytics/users/(?P<user_id>\d+)',
				__( 'Read a viewer\'s history', 'mediashield' ),
				__( 'What one member watched and how far.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'total total_pages videos_watched', 'integer' ) + self::props( 'user', 'object' ) + self::props( 'sessions', 'array' ),
				),
			),
			'mediashield/read-milestones'       => array(
				'GET',
				$ns . '/analytics/milestones',
				__( 'Read watch milestones', 'mediashield' ),
				__( 'How many viewers reached 25, 50, 75 and 100 percent.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => array(),
					'list'   => true,
				),
			),
			'mediashield/end-member-sessions'   => array(
				'POST',
				$ns . '/session/revoke-user',
				__( 'End a member\'s playback sessions', 'mediashield' ),
				__( 'Stop every video a member is watching now, for example on a shared account.', 'mediashield' ),
				array(
					'is'      => 'destructive idempotent',
					'output'  => self::props( 'success', 'boolean' ) + self::props( 'revoked user_id', 'integer' ),
					'confirm' => true,
				),
			),
		);

		/**
		 * Add abilities that run a MediaShield route (MediaShield Pro adds its own here).
		 *
		 * @param array $rows name => [ method, full route, label, description, extra ], see definitions().
		 */
		return (array) apply_filters( 'mediashield_abilities', $rows );
	}

	/**
	 * What the product is, its settings, its setup and its demo content: the
	 * same abilities in every Wbcom product (Central Command Standard).
	 *
	 * @since 1.4.7
	 */
	private static function site_rows(): array {
		$list   = static fn( array $item ): array => array(
			'type'  => 'array',
			'items' => $item,
		);
		$object = static fn( array $properties ): array => array(
			'type'       => 'object',
			'properties' => $properties,
		);
		$text   = array( 'type' => 'string' );
		// Text first: a value that comes as text stays text until the setting's own type is known.
		$value  = array(
			'type'  => array( 'string', 'integer', 'number', 'boolean', 'array' ),
			'items' => $text,
		);
		$counts = array(
			'type'                 => 'object',
			'additionalProperties' => array( 'type' => 'integer' ),
		);
		$maybe  = array( 'string', 'null' );

		$setup_input = array();
		$fields      = SettingsCatalog::fields();
		foreach ( Setup::SETTINGS as $id ) {
			$setup_input[ $id ] = array_intersect_key( $fields[ $id ], array( 'description' => 1 ) ) + SettingsCatalog::json_type( $fields[ $id ] );
		}
		$kinds = array();
		foreach ( DemoContent::KINDS as $kind => list( $default, $min, $max ) ) {
			$kinds[ $kind ] = array(
				'type'    => 'integer',
				'default' => $default,
				'minimum' => $min,
				'maximum' => $max,
			);
		}

		return array(
			'mediashield/describe'          => array(
				'',
				'',
				__( 'Describe MediaShield', 'mediashield' ),
				__( 'What the product is for, its version and licence state, and what can be seeded and configured.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'name summary version licence' ) + self::props( 'pro_active', 'boolean' ) + array(
						'does'              => $list( $text ),
						'needs'             => $list( $text ),
						'demo_kinds'        => $list( $object( self::props( 'id label' ) + self::props( 'default', 'integer' ) ) ),
						'settings_sections' => $list( $object( self::props( 'id label' ) ) ),
					),
					'run'    => array( __CLASS__, 'describe' ),
				),
			),
			'mediashield/get-site-overview' => array(
				'',
				'',
				__( 'Get site overview', 'mediashield' ),
				__( 'How many videos, playlists, tags and views there are.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => array( 'counts' => $counts ),
					'run'    => array( __CLASS__, 'overview' ),
				),
			),
			'mediashield/get-settings'      => array(
				'',
				'',
				__( 'Get settings', 'mediashield' ),
				__( 'The settings with their value, default and choices. Search in plain words, or ask for one section.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'input'  => array(
						'search'  => $text + array( 'description' => __( 'Words to look for, for example "watermark".', 'mediashield' ) ),
						'section' => $text + array( 'enum' => array_keys( SettingsCatalog::sections() ) ),
					),
					'output' => array(
						'settings' => $list(
							$object(
								self::props( 'id label description section where type' ) + array(
									'value'   => $value,
									'default' => $value,
									'choices' => $list( $object( self::props( 'value label' ) ) ),
								)
							)
						),
					),
					'run'    => static fn( array $input ): array => array( 'settings' => SettingsCatalog::read( (string) ( $input['search'] ?? '' ), (string) ( $input['section'] ?? '' ) ) ),
				),
			),
			'mediashield/update-settings'   => array(
				'',
				'',
				__( 'Update settings', 'mediashield' ),
				__( 'Change settings by ID. When one value is wrong, nothing is changed. The answer has the old values, so a change can be put back.', 'mediashield' ),
				array(
					'is'       => 'destructive idempotent',
					'input'    => array(
						'settings' => array(
							'type'                 => 'object',
							'description'          => __( 'Setting ID => new value, with the IDs from get-settings.', 'mediashield' ),
							'minProperties'        => 1,
							'additionalProperties' => $value,
						),
					),
					'required' => array( 'settings' ),
					'output'   => array(
						'changed' => $list(
							$object(
								self::props( 'id' ) + array(
									'old' => $value,
									'new' => $value,
								)
							)
						),
					),
					'run'      => static function ( array $input, bool $dry_run ) {
						$changed = SettingsCatalog::update( (array) $input['settings'], $dry_run );
						return is_wp_error( $changed ) ? $changed : array( 'changed' => $changed );
					},
				),
			),
			'mediashield/get-setup-state'   => array(
				'',
				'',
				__( 'Get setup state', 'mediashield' ),
				__( 'Whether MediaShield is ready to use, step by step, with what is missing and where to fix it.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'complete', 'boolean' ) + array(
						'steps' => $list( $object( self::props( 'id label where' ) + self::props( 'done required', 'boolean' ) + self::props( 'missing', $maybe ) ) ),
					),
					'run'    => static fn(): array => Setup::state(),
				),
			),
			'mediashield/run-setup'         => array(
				'',
				'',
				__( 'Run setup', 'mediashield' ),
				__( 'Do what the setup wizard does: save its choices and mark it finished. What the owner already set is kept.', 'mediashield' ),
				array(
					'is'     => 'idempotent',
					'input'  => $setup_input,
					'output' => self::props( 'complete', 'boolean' ) + array(
						'changes' => $list( $text ),
						'kept'    => $list( $text ),
					),
					'run'    => static fn( array $input, bool $dry_run ) => Setup::run( $input, $dry_run ),
				),
			),
			'mediashield/get-demo-state'    => array(
				'',
				'',
				__( 'Get demo state', 'mediashield' ),
				__( 'Whether demo content is on the site, and how much.', 'mediashield' ),
				array(
					'is'     => 'readonly idempotent',
					'output' => self::props( 'present', 'boolean' ) + self::props( 'build_id next_step', $maybe ) + array(
						'counts' => $counts,
						'notes'  => $list( $text ),
					),
					'run'    => static fn(): array => DemoContent::state(),
				),
			),
			'mediashield/seed-demo'         => array(
				'',
				'',
				__( 'Add demo content', 'mediashield' ),
				__( 'Add example videos (free films on YouTube), a playlist and views, so the reports have something to show. Sends no email. A second run adds nothing.', 'mediashield' ),
				array(
					'is'     => 'idempotent',
					'input'  => array(
						'kinds'      => array(
							'type'                 => 'object',
							'additionalProperties' => false,
							'properties'           => $kinds,
						),
						'profile'    => array(
							'type'                 => 'object',
							'description'          => __( 'Passed to the wbcom_demo_content filter, which can rewrite the words.', 'mediashield' ),
							'additionalProperties' => false,
							'properties'           => self::props( 'business audience tone language' ),
						),
						'people'     => array(
							'type'        => 'array',
							'description' => __( 'User IDs that own the videos and watch them. Without them the videos are yours and every view is by a visitor.', 'mediashield' ),
							'maxItems'    => 200,
							'items'       => array( 'type' => 'integer' ),
						),
						'start_date' => $text + array(
							'description' => __( 'First day of the views, YYYY-MM-DD. Default 90 days ago.', 'mediashield' ),
							'pattern'     => '^\\d{4}-\\d{2}-\\d{2}$',
						),
						'step'       => $text + array( 'description' => __( 'next_step of the previous answer. This demo needs one step, so it is never set.', 'mediashield' ) ),
					),
					'output' => self::props( 'next_step', $maybe ) + array(
						'created' => array(
							'type'                 => 'object',
							'additionalProperties' => $list( array( 'type' => 'integer' ) ),
						),
						'counts'  => $counts,
						'notes'   => $list( $text ),
					),
					'run'    => static fn( array $input, bool $dry_run ) => DemoContent::seed( $input, $dry_run ),
				),
			),
			'mediashield/remove-demo'       => array(
				'',
				'',
				__( 'Remove demo content', 'mediashield' ),
				__( 'Delete the demo videos and playlist for good, with every view of them. Your own videos stay.', 'mediashield' ),
				array(
					'is'      => 'destructive idempotent',
					'confirm' => true,
					'output'  => array(
						'removed' => $counts,
						'notes'   => $list( $text ),
					),
					'run'     => static fn( array $input, bool $dry_run ): array => DemoContent::remove( $dry_run ),
				),
			),
		);
	}

	/**
	 * What MediaShield is, for an installer or AI client that has never seen it.
	 *
	 * @since 1.4.7
	 */
	public static function describe(): array {
		$sections = array();
		foreach ( SettingsCatalog::sections() as $id => $label ) {
			$sections[] = compact( 'id', 'label' );
		}
		$labels = array(
			'videos'    => __( 'Videos', 'mediashield' ),
			'playlists' => __( 'Playlists', 'mediashield' ),
			'views'     => __( 'Views', 'mediashield' ),
		);
		$kinds  = array();
		foreach ( DemoContent::KINDS as $id => $range ) {
			$kinds[] = array(
				'id'      => $id,
				'label'   => $labels[ $id ],
				'default' => $range[0],
			);
		}
		/**
		 * Filter what mediashield/describe answers.
		 *
		 * @since 1.4.7
		 *
		 * @param array $about Answer.
		 */
		return (array) apply_filters(
			'mediashield_describe',
			array(
				'name'              => __( 'MediaShield', 'mediashield' ),
				'summary'           => __( 'Protected videos with a watermark, access rules, playlists and watch reports.', 'mediashield' ),
				'version'           => MEDIASHIELD_VERSION,
				'licence'           => 'free',
				'pro_active'        => false,
				'does'              => array( 'learn' ),
				'needs'             => array(),
				'demo_kinds'        => $kinds,
				'settings_sections' => $sections,
			)
		);
	}

	/**
	 * The totals an owner asks for first.
	 *
	 * @since 1.4.7
	 */
	public static function overview(): array {
		// Every count but the trash and the editor's own empty drafts, as the Videos list has it.
		$posts = static fn( string $type ): int => array_sum(
			array_diff_key(
				(array) wp_count_posts( $type ),
				array(
					'trash'      => 1,
					'auto-draft' => 1,
					'inherit'    => 1,
				)
			)
		);

		/**
		 * Filter the totals in mediashield/get-site-overview.
		 *
		 * @since 1.4.7
		 *
		 * @param array<string,int> $counts Object => total.
		 */
		$counts = (array) apply_filters(
			'mediashield_site_overview',
			array(
				'videos'    => $posts( 'mediashield_video' ),
				'playlists' => $posts( 'mediashield_playlist' ),
				'tags'      => \MediaShield\Tags\TagManager::list( 1 )['total'],
				'views'     => \MediaShield\Access\SessionManager::count_played(),
			)
		);
		return array( 'counts' => $counts );
	}

	/**
	 * Register every ability whose route is live.
	 */
	public static function register_abilities(): void {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		$routes = rest_get_server()->get_routes();

		foreach ( self::definitions() as $name => $def ) {
			list( $method, $route, $label, $description, $extra ) = $def;
			$handler = self::handler( $routes[ $route ] ?? array(), $method );
			if ( null === $handler && empty( $extra['run'] ) && ! doing_action( 'rest_api_init' ) ) {
				continue; // No route (feature or plugin off): no ability. While routes are still being added, permitted() decides.
			}
			$is       = array_fill_keys( explode( ' ', $extra['is'] ), true );
			$readonly = isset( $is['readonly'] );
			$output   = $extra['output'] + ( $readonly || ! empty( $extra['list'] ) ? array() : self::props( 'dry_run', 'boolean' ) );

			/**
			 * Filter whether AI tools and the REST API can see an ability. Only administrators can run it either way.
			 *
			 * @since 1.4.7
			 *
			 * @param bool   $public Default true.
			 * @param string $name   Ability name.
			 */
			$public = (bool) apply_filters( 'mediashield_ability_public', true, $name );

			$args = array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'ability_class'       => Ability::class,
				'schemas'             => static fn() => array(
					self::input_schema( $route, (array) ( self::live( $def )['args'] ?? array() ), $extra, ! $readonly ),
					self::output_schema( $output, ! empty( $extra['list'] ), $readonly ),
				),
				'execute_callback'    => static fn( $input = array() ) => self::run( $def, (array) $input ),
				'permission_callback' => static fn( $input = array() ) => current_user_can( self::CAPABILITY ) ? self::permitted( $def, (array) $input ) : false,
				'meta'                => array(
					'public'       => $public,
					'show_in_rest' => $public,
					'annotations'  => array(
						'readonly'    => $readonly,
						'destructive' => isset( $is['destructive'] ),
						'idempotent'  => isset( $is['idempotent'] ),
						'open_world'  => isset( $is['open_world'] ),
					),
				),
			);
			if ( is_wp_version_compatible( '7.2' ) ) {
				$args['required_capabilities'] = array( self::CAPABILITY );
			}
			wp_register_ability( $name, $args );
		}
	}

	/**
	 * Properties of one type: 'id title' => id, title.
	 *
	 * @param string          $names Names, separated by spaces.
	 * @param string|string[] $type  JSON Schema type.
	 * @return array<string, array>
	 */
	public static function props( string $names, $type = 'string' ): array {
		return array_fill_keys( explode( ' ', $names ), array( 'type' => $type ) );
	}

	/**
	 * Output schema. A route may answer more fields than the ones named here.
	 *
	 * @param array $properties Properties.
	 * @param bool  $is_list    The answer is a list of them.
	 * @param bool  $readonly   A read always has every property; a dry run of a write has only dry_run.
	 */
	private static function output_schema( array $properties, bool $is_list, bool $readonly ): array {
		$item = array( 'type' => 'object' );
		if ( $properties ) {
			$item['properties'] = $properties;
			if ( $readonly || $is_list ) {
				$item['required'] = array_keys( $properties );
			}
		}
		if ( ! $is_list ) {
			return $item;
		}
		return array(
			'type'  => 'array',
			'items' => $item,
		);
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
	 * The live endpoint of a row; null when it has none.
	 *
	 * @param array $def Definition row.
	 */
	private static function live( array $def ): ?array {
		return self::handler( rest_get_server()->get_routes()[ $def[1] ] ?? array(), $def[0] );
	}

	/**
	 * Input schema: the route's path placeholders plus its own arguments, minus fixed input.
	 *
	 * @param string $route Full route pattern.
	 * @param array  $args  The endpoint's registered args.
	 * @param array  $extra The row's extra: fixed, confirm, input and required are read.
	 * @param bool   $write The ability changes something.
	 */
	public static function input_schema( string $route, array $args, array $extra = array(), bool $write = false ): array {
		$fixed      = $extra['fixed'] ?? array();
		$properties = $extra['input'] ?? array();
		$required   = $extra['required'] ?? array();
		preg_match_all( '/\(\?P<([a-z_]+)>([^)]+)\)/', $route, $m, PREG_SET_ORDER );
		foreach ( $m as $placeholder ) {
			$properties[ $placeholder[1] ] = array( 'type' => str_contains( $placeholder[2], '\d' ) ? 'integer' : 'string' );
			$required[]                    = $placeholder[1];
		}
		foreach ( $args as $key => $arg ) {
			if ( ! isset( $properties[ $key ] ) && ! isset( $fixed[ $key ] ) && is_array( $arg ) ) {
				$properties[ $key ] = array_intersect_key( $arg, array_flip( self::SCHEMA_KEYS ) );
				if ( ! empty( $arg['required'] ) ) {
					$required[] = $key;
				}
				if ( array_key_exists( 'validate_callback', $arg ) && null === $arg['validate_callback'] ) {
					// The route takes any shape here (core's title and content take a string or { raw }).
					unset( $properties[ $key ]['type'], $properties[ $key ]['properties'] );
				}
				$properties[ $key ] += array( 'type' => array( 'string', 'object' ) ); // Core warns about input without a type.
			}
		}
		$runs = isset( $extra['run'] );
		if ( $write && ( $runs || $args || $properties ) ) {
			$properties['dry_run'] = array(
				'type'        => 'boolean',
				'description' => __( 'Only check the input. Nothing is changed.', 'mediashield' ),
			);
		}
		if ( ! empty( $extra['confirm'] ) ) {
			$properties['confirm'] = array(
				'type'        => 'boolean',
				'description' => __( 'Must be true. Ask the owner first.', 'mediashield' ),
			);
		}
		$schema = array(
			'type'                 => 'object',
			// A write route that declares no args reads its whole JSON body itself (milestone
			// actions) and validates it there, so its fields pass through.
			'additionalProperties' => $write && ! $args && ! $runs,
		);
		if ( $properties ) {
			$schema['properties'] = $properties;
		}
		if ( $required ) {
			$schema['required'] = $required;
		} else {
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
		$input                  = ( $def[4]['fixed'] ?? array() ) + $input;
		unset( $input['dry_run'], $input['confirm'] );
		$path    = preg_replace_callback(
			'/\(\?P<([a-z_]+)>[^)]+\)/',
			static function ( array $m ) use ( &$input ): string {
				$value = (string) ( $input[ $m[1] ] ?? '' );
				unset( $input[ $m[1] ] );
				return rawurlencode( $value );
			},
			$route
		);
		$request = new WP_REST_Request( $method, $path );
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
		if ( isset( $def[4]['run'] ) ) {
			return true; // Administrators only, checked by the caller.
		}
		$handler = self::live( $def );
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
		$extra   = $def[4];
		$dry_run = rest_sanitize_boolean( $input['dry_run'] ?? false );
		$confirm = $dry_run || empty( $extra['confirm'] ) || rest_sanitize_boolean( $input['confirm'] ?? false );
		if ( isset( $extra['run'] ) && $confirm ) {
			$data = ( $extra['run'] )( $input, $dry_run );
			return is_wp_error( $data ) || str_contains( $extra['is'], 'readonly' ) ? $data : array( 'dry_run' => $dry_run ) + $data;
		}
		$request = self::request( $def, $input );
		if ( $dry_run ) {
			$handler = (array) self::live( $def );
			if ( empty( $handler['args'] ) && ! str_contains( $def[1], '(?P<' ) ) {
				return new WP_Error( 'mediashield_no_dry_run', __( 'This ability has no dry run. Nothing was changed.', 'mediashield' ), array( 'status' => 400 ) );
			}
			$request->set_attributes( $handler );
			$valid = $request->has_valid_params();
			if ( is_wp_error( $valid ) ) {
				return $valid;
			}
			return empty( $extra['list'] ) ? array( 'dry_run' => true ) : array();
		}
		if ( ! $confirm ) {
			return new WP_Error( 'mediashield_confirm_required', __( 'Ask the owner, then send confirm: true.', 'mediashield' ), array( 'status' => 400 ) );
		}

		$response = rest_do_request( $request );
		if ( $response->is_error() ) {
			return self::response_error( $response );
		}
		$data = $response->get_data() ?? array( 'done' => true ); // A delete answers 204 without a body.
		$data = json_decode( (string) wp_json_encode( $data ), true );
		if ( empty( $extra['list'] ) && ! str_contains( $extra['is'], 'readonly' ) ) {
			$data['dry_run'] = false;
		}
		// Each documented field with its type; some tables answer numbers as text.
		return rest_sanitize_value_from_schema(
			array_diff_key( $data, array_flip( $extra['hide'] ?? array() ) ),
			self::output_schema( $extra['output'], ! empty( $extra['list'] ), true )
		);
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
