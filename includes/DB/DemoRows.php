<?php
/**
 * Demo rows of the plugin's own tables, written straight to the tables. No hook runs,
 * so no points, no lesson completion and no email come from a demo view.
 *
 * @package MediaShield
 */

namespace MediaShield\DB;

defined( 'ABSPATH' ) || exit;

/**
 * Playlist items, views and milestones of the demo videos. They go with their video or playlist.
 */
class DemoRows {

	/**
	 * How many views these videos have.
	 *
	 * @param int[] $videos Video IDs.
	 */
	public static function views( array $videos ): int {
		global $wpdb;
		if ( ! $videos ) {
			return 0;
		}
		$in = implode( ',', array_fill( 0, count( $videos ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- %d placeholders, at most four.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}ms_watch_sessions WHERE video_id IN ({$in})", $videos ) );
	}

	/**
	 * Add one finished view.
	 *
	 * @param array $view  Columns of ms_watch_sessions.
	 * @param int[] $marks Milestones the member reached in it.
	 */
	public static function add_view( array $view, array $marks ): void {
		global $wpdb;
		$view += array(
			'session_token' => wp_generate_password( 32, false ),
			'is_active'     => 0,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert.
		$wpdb->insert( "{$wpdb->prefix}ms_watch_sessions", $view );
		$session = (int) $wpdb->insert_id;
		foreach ( $marks as $mark ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert.
			$wpdb->insert(
				"{$wpdb->prefix}ms_milestones",
				array(
					'video_id'      => $view['video_id'],
					'user_id'       => $view['user_id'],
					'milestone_pct' => $mark,
					'reached_at'    => $view['last_heartbeat'],
					'session_id'    => $session,
				)
			);
		}
	}

	/**
	 * Put a video in a playlist.
	 *
	 * @param int    $playlist Playlist ID.
	 * @param int    $video    Video ID.
	 * @param int    $order    Place in the list, from 0.
	 * @param string $gmt      When, as a UTC datetime.
	 */
	public static function add_playlist_item( int $playlist, int $video, int $order, string $gmt ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert.
		$wpdb->insert(
			"{$wpdb->prefix}ms_playlist_items",
			array(
				'playlist_id' => $playlist,
				'video_id'    => $video,
				'sort_order'  => $order,
				'added_at'    => $gmt,
			)
		);
	}
}
