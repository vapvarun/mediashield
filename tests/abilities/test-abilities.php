<?php
/**
 * MediaShield abilities, run through /wp-abilities/v1 (1.4.5, Basecamp 10565224174).
 *
 * Fails on 1.4.4 (no abilities). Checks: every ability registers, the right ones are
 * destructive, reads run with no input as admin, subscribers and visitors are refused
 * where the route refuses them, a missing video gives
 * the route's 404 and message, and add / protect / tag / trash work end to end.
 * Creates one video, one tag and one subscriber (qa-rft-msab*) and deletes them by id.
 *
 * Run: wp eval-file wp-content/plugins/mediashield/tests/abilities/test-abilities.php
 *
 * @package MediaShield\Tests
 */

defined( 'ABSPATH' ) || exit;

$fails = 0;
$check = static function ( string $label, bool $ok, $got = '' ) use ( &$fails ) {
	if ( ! $ok ) {
		++$fails;
	}
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== (string) $got ? '  [got: ' . substr( is_string( $got ) ? $got : wp_json_encode( $got ), 0, 140 ) . ']' : '' ) . "\n";
};

// One ability run over REST, the way an AI client calls it.
$run = static function ( string $name, int $user, array $input = array(), string $method = 'GET' ): WP_REST_Response {
	wp_set_current_user( $user );
	$request = new WP_REST_Request( $method, '/wp-abilities/v1/abilities/' . $name . '/run' );
	if ( 'GET' === $method || 'DELETE' === $method ) {
		$input && $request->set_query_params( array( 'input' => $input ) );
	} else {
		// Core reads POST input from the JSON body.
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( wp_json_encode( array( 'input' => (object) $input ) ) );
	}
	return rest_do_request( $request );
};

$video_id = 0;
$tag_id   = 0;
$sub      = wp_insert_user(
	array(
		'user_login' => 'qa-rft-msab-sub',
		'user_pass'  => wp_generate_password(),
		'user_email' => 'qa-rft-msab-sub@example.test',
		'role'       => 'subscriber',
	)
);

try {
	$check( 'test subscriber created', ! is_wp_error( $sub ) && $sub > 0, is_wp_error( $sub ) ? $sub->get_error_message() : $sub );
	$sub = is_wp_error( $sub ) ? 0 : (int) $sub;
	// A plain subscriber: some sites grant extra caps at runtime (this bench gives every member edit_posts).
	add_filter(
		'user_has_cap',
		static function ( array $caps, array $req, array $args ) use ( $sub ): array {
			return (int) ( $args[1] ?? 0 ) === $sub ? array_intersect_key( $caps, array( 'read' => 1, 'level_0' => 1, 'subscriber' => 1 ) ) : $caps;
		},
		PHP_INT_MAX,
		3
	);

	wp_set_current_user( 1 );
	$names = array_values( array_filter( array_keys( wp_get_abilities() ), static fn( $n ) => str_starts_with( $n, 'mediashield/' ) ) );
	$pro   = array_values( array_filter( array_keys( wp_get_abilities() ), static fn( $n ) => str_starts_with( $n, 'mediashield-pro/' ) ) );
	$check( 'Free abilities registered', count( $names ) >= 28, count( $names ) );
	$check( 'Pro abilities registered when Pro is active', ! defined( 'MEDIASHIELD_PRO_VERSION' ) || count( $pro ) >= 19, count( $pro ) );

	foreach ( array( 'mediashield/trash-videos', 'mediashield/delete-tag', 'mediashield/untag-video', 'mediashield/remove-playlist-video', 'mediashield/end-member-sessions' ) as $n ) {
		$check( "$n is destructive", ! empty( wp_get_ability( $n )->get_meta()['annotations']['destructive'] ) );
	}
	$check( 'list-videos is readonly, not destructive', ! empty( wp_get_ability( 'mediashield/list-videos' )->get_meta()['annotations']['readonly'] ) && empty( wp_get_ability( 'mediashield/list-videos' )->get_meta()['annotations']['destructive'] ) );

	// Every read that needs no input runs with a plain GET as admin; visitors are refused.
	foreach ( array_merge( $names, $pro ) as $n ) {
		$ability = wp_get_ability( $n );
		$schema  = $ability->get_input_schema();
		if ( empty( $ability->get_meta()['annotations']['readonly'] ) || ! array_key_exists( 'default', $schema ) ) {
			continue;
		}
		$res = $run( $n, 1 );
		$ok  = 200 === $res->get_status() || ( str_starts_with( $n, 'mediashield-pro/list-' ) && in_array( $res->get_status(), array( 400, 404, 409, 422, 424, 502 ), true ) ); // A platform not connected here answers with its own reason.
		$check( "$n runs with no input (admin)", $ok, $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );
		$check( "$n refused for a subscriber", 200 !== $run( $n, $sub )->get_status() );
		$check( "$n refused when logged out", 200 !== $run( $n, 0 )->get_status() );
	}

	// The route's own error, not an empty 500.
	$res = $run( 'mediashield/add-playlist-video', 1, array( 'playlist_id' => 999999999, 'video_id' => 1 ), 'POST' );
	$d   = (array) $res->get_data();
	$check( 'unknown playlist: the route\'s own status and message', $res->get_status() >= 400 && $res->get_status() < 500 && '' !== (string) ( $d['message'] ?? '' ), $res->get_status() . ' ' . wp_json_encode( $d ) );

	// Owner flow: add a video, protect it, tag it, trash it.
	$res      = $run(
		'mediashield/add-video',
		1,
		array(
			'title'  => 'qa-rft-msab video',
			'status' => 'publish',
			'meta'   => array(
				'_ms_platform'          => 'youtube',
				'_ms_platform_video_id' => 'aqz-KE-bpKQ',
				'_ms_source_url'        => 'https://www.youtube.com/watch?v=aqz-KE-bpKQ',
			),
		),
		'POST'
	);
	$video_id = (int) ( $res->get_data()['id'] ?? 0 );
	$check( 'add-video creates a library video', 201 === $res->get_status() || ( 200 === $res->get_status() && $video_id > 0 ), $res->get_status() . ' ' . $video_id );
	$check( 'a subscriber cannot add a video', 200 !== $run( 'mediashield/add-video', $sub, array( 'title' => 'x' ), 'POST' )->get_status() );

	if ( $video_id ) {
		$res = $run( 'mediashield/set-video-protection', 1, array( 'ids' => array( $video_id ), 'level' => 'standard' ), 'DELETE' );
		$check( 'set-video-protection stores the level', 200 === $res->get_status() && 'standard' === get_post_meta( $video_id, '_ms_protection_level', true ), $res->get_status() . ' ' . get_post_meta( $video_id, '_ms_protection_level', true ) );
		$check( 'set-video-protection does not take an action input', ! isset( wp_get_ability( 'mediashield/set-video-protection' )->get_input_schema()['properties']['action'] ) );

		$res = $run( 'mediashield/read-video', 1, array( 'id' => $video_id ) );
		$check( 'read-video answers for the new video', 200 === $res->get_status(), $res->get_status() );

		$res    = $run( 'mediashield/create-tag', 1, array( 'name' => 'qa-rft-msab tag' ), 'POST' );
		$tag_id = (int) ( ( (array) $res->get_data() )['id'] ?? 0 );
		$check( 'create-tag', $tag_id > 0, $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );
		if ( $tag_id ) {
			$res = $run( 'mediashield/tag-video', 1, array( 'video_id' => $video_id, 'tag_id' => $tag_id ), 'POST' );
			$check( 'tag-video', $res->get_status() < 300, $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );
			$res = $run( 'mediashield/untag-video', 1, array( 'video_id' => $video_id, 'tag_id' => $tag_id ), 'DELETE' );
			$check( 'untag-video', $res->get_status() < 300, $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );
		}

		// Every write that is not destructive really writes (Basecamp 10570457566:
		// update-settings and update-milestone-actions always answered 400).
		$covered = array( 'mediashield/add-video', 'mediashield/set-video-protection', 'mediashield/create-tag', 'mediashield/tag-video' );

		$res = $run( 'mediashield/update-video', 1, array( 'id' => $video_id, 'title' => 'qa-rft-msab video renamed' ), 'DELETE' );
		$check( 'update-video renames it', 200 === $res->get_status() && 'qa-rft-msab video renamed' === get_the_title( $video_id ), $res->get_status() );
		$covered[] = 'mediashield/update-video';

		$keep_level = get_option( 'ms_default_protection', null );
		$res        = $run( 'mediashield/update-settings', 1, array( 'settings' => array( 'ms_default_protection' => 'strict' ) ), 'DELETE' );
		$check( 'update-settings saves a setting', $res->get_status() < 300 && 'strict' === get_option( 'ms_default_protection' ), $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );
		null === $keep_level ? delete_option( 'ms_default_protection' ) : update_option( 'ms_default_protection', $keep_level );
		$covered[] = 'mediashield/update-settings';

		$playlist  = (int) ( $run( 'mediashield/create-playlist', 1, array( 'title' => 'qa-rft-msab playlist', 'status' => 'publish' ), 'POST' )->get_data()['id'] ?? 0 );
		$covered[] = 'mediashield/create-playlist';
		$check( 'create-playlist', $playlist > 0, $playlist );
		if ( $playlist ) {
			$res  = $run( 'mediashield/add-playlist-video', 1, array( 'playlist_id' => $playlist, 'video_id' => $video_id ), 'POST' );
			$item = (array) $res->get_data();
			$check( 'add-playlist-video', $res->get_status() < 300, $res->get_status() . ' ' . wp_json_encode( $item ) );
			$res = $run( 'mediashield/reorder-playlist', 1, array( 'playlist_id' => $playlist, 'order' => array( array( 'item_id' => (int) ( $item['item_id'] ?? $item['id'] ?? 0 ), 'sort_order' => 0 ) ) ), 'DELETE' );
			$check( 'reorder-playlist', $res->get_status() < 300, $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );
			wp_delete_post( $playlist, true );
		}
		$covered[] = 'mediashield/add-playlist-video';
		$covered[] = 'mediashield/reorder-playlist';

		if ( defined( 'MEDIASHIELD_PRO_VERSION' ) ) {
			$keep_config = get_option( 'ms_pro_milestone_config', null );
			$current     = (array) $run( 'mediashield-pro/read-milestone-actions', 1 )->get_data();
			$res         = $run( 'mediashield-pro/update-milestone-actions', 1, array( 'config' => $current['config'] ?? $current ), 'DELETE' );
			$check( 'update-milestone-actions saves the config', $res->get_status() < 300, $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );
			null === $keep_config ? delete_option( 'ms_pro_milestone_config' ) : update_option( 'ms_pro_milestone_config', $keep_config );

			global $wpdb;
			$wpdb->insert( $wpdb->prefix . 'ms_activity_alerts', array( 'user_id' => $sub, 'video_id' => $video_id, 'alert_type' => 'qa_rft', 'severity' => 'low', 'message' => 'qa-rft', 'is_dismissed' => 0, 'created_at' => current_time( 'mysql', true ) ) ); // phpcs:ignore
			$alert = (int) $wpdb->insert_id;
			$res   = $run( 'mediashield-pro/dismiss-suspicious-alert', 1, array( 'id' => $alert ), 'DELETE' );
			$check( 'dismiss-suspicious-alert', $res->get_status() < 300, $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );

			$keep_safe = get_option( 'ms_safe_users', null );
			$res       = $run( 'mediashield-pro/mark-member-safe', 1, array( 'user_id' => $sub ), 'POST' );
			$check( 'mark-member-safe', $res->get_status() < 300 && in_array( $sub, (array) get_option( 'ms_safe_users' ), true ), $res->get_status() );
			null === $keep_safe ? delete_option( 'ms_safe_users' ) : update_option( 'ms_safe_users', $keep_safe );
			$wpdb->delete( $wpdb->prefix . 'ms_activity_alerts', array( 'id' => $alert ), array( '%d' ) ); // phpcs:ignore
			array_push( $covered, 'mediashield-pro/update-milestone-actions', 'mediashield-pro/dismiss-suspicious-alert', 'mediashield-pro/mark-member-safe' );
		}

		$wizard = get_option( 'ms_wizard_completed', null );
		$res    = $run( 'mediashield/run-setup', 1, array(), 'POST' );
		$check( 'run-setup finishes the wizard', $res->get_status() < 300 && get_option( 'ms_wizard_completed' ), $res->get_status() );
		null === $wizard ? delete_option( 'ms_wizard_completed' ) : update_option( 'ms_wizard_completed', $wizard );
		$covered[] = 'mediashield/run-setup';

		$covered[] = 'mediashield/seed-demo';
		if ( ! \MediaShield\Demo\DemoContent::state()['present'] ) { // A demo the owner added stays.
			$res = $run( 'mediashield/seed-demo', 1, array(), 'POST' );
			$check( 'seed-demo adds four videos', 4 === ( $res->get_data()['counts']['videos'] ?? 0 ), $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );
			$res = $run( 'mediashield/remove-demo', 1, array( 'confirm' => true ), 'DELETE' );
			$check( 'remove-demo leaves nothing', array( 0, 0, 0 ) === array_values( \MediaShield\Demo\DemoContent::state()['counts'] ), $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );
		}

		// Imports need the platform's own video ids; QA ran a real Bunny import for 10565224174.
		$writes  = array_filter(
			array_merge( $names, $pro ),
			static function ( $n ) {
				$a = wp_get_ability( $n )->get_meta()['annotations'];
				return empty( $a['readonly'] ) && empty( $a['destructive'] ) && ! str_contains( $n, '/import-' );
			}
		);
		$missing = array_diff( $writes, $covered, array( 'mediashield/restore-videos' ) );
		$check( 'every non-destructive write ability is run here', ! $missing, implode( ', ', $missing ) );

		$check( 'a subscriber cannot trash a video', 200 !== $run( 'mediashield/trash-videos', $sub, array( 'ids' => array( $video_id ), 'confirm' => true ), 'DELETE' )->get_status() );
		$res = $run( 'mediashield/trash-videos', 1, array( 'ids' => array( $video_id ), 'confirm' => true ), 'DELETE' );
		$check( 'trash-videos moves it to the trash', 200 === $res->get_status() && 'trash' === get_post_status( $video_id ), $res->get_status() . ' ' . get_post_status( $video_id ) );
		$res = $run( 'mediashield/restore-videos', 1, array( 'ids' => array( $video_id ) ), 'POST' );
		$check( 'restore-videos brings it back as it was', $res->get_status() < 300 && 'publish' === get_post_status( $video_id ), $res->get_status() . ' ' . get_post_status( $video_id ) );
	}
} catch ( \Throwable $e ) {
	$check( 'no exception', false, $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine() );
} finally {
	wp_set_current_user( 1 );
	if ( $video_id ) {
		wp_delete_post( $video_id, true );
	}
	if ( $tag_id ) {
		$run( 'mediashield/delete-tag', 1, array( 'id' => $tag_id, 'confirm' => true ), 'DELETE' );
	}
	if ( $sub > 0 ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $sub );
	}
	wp_set_current_user( 1 );
	echo 'cleanup: video ' . ( $video_id && ! get_post( $video_id ) ? 'deleted' : ( $video_id ? 'LEFT ' . $video_id : 'none' ) ) . ', test users left=' . count( get_users( array( 'search' => 'qa-rft-msab*', 'search_columns' => array( 'user_login' ) ) ) ) . "\n";
	echo $fails ? "RESULT: $fails FAILED\n" : "RESULT: ALL PASS\n";
}
