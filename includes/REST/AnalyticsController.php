<?php
/**
 * REST API controller for analytics data.
 *
 * Routes:
 *   GET /mediashield/v1/analytics/overview  — Dashboard overview stats
 *   GET /mediashield/v1/videos/<id>/stats   — Per-video stats
 *   GET /mediashield/v1/analytics/milestones — Paginated milestones
 *   GET /mediashield/v1/analytics/users      — User watch history
 *   GET /mediashield/v1/analytics/users/<id> — Single user drill-down
 *
 * @package MediaShield\REST
 */

namespace MediaShield\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use MediaShield\Access\SessionManager;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

/**
 * Class AnalyticsController
 *
 * REST API controller for analytics data.
 *
 * @since 1.0.0
 */
class AnalyticsController extends WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'mediashield/v1';

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/analytics/overview',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_overview' ),
				'permission_callback' => array( $this, 'admin_check' ),
				'args'                => array(
					'period' => array(
						'type'              => 'string',
						'default'           => '7d',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/videos/(?P<id>\d+)/stats',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_video_stats' ),
				'permission_callback' => function ( WP_REST_Request $request ) {
					return \MediaShield\CPT\VideoPostType::rest_video_gate( (int) $request['id'], $this->admin_check( $request ) );
				},
			)
		);

		register_rest_route(
			$this->namespace,
			'/analytics/milestones',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_milestones' ),
				'permission_callback' => array( $this, 'admin_check' ),
				'args'                => array(
					'per_page' => array(
						'type'              => 'integer',
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'page'     => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'video_id' => array(
						'type'              => 'integer',
						'default'           => 0,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/analytics/users',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_users' ),
				'permission_callback' => array( $this, 'admin_check' ),
				'args'                => array(
					'per_page' => array(
						'type'              => 'integer',
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'page'     => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
					'search'   => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/analytics/users/(?P<user_id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_user_detail' ),
				'permission_callback' => array( $this, 'admin_check' ),
				'args'                => array(
					'per_page' => array(
						'type'              => 'integer',
						'default'           => 20,
						'sanitize_callback' => 'absint',
					),
					'page'     => array(
						'type'              => 'integer',
						'default'           => 1,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/analytics/my-videos',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_my_videos' ),
				'permission_callback' => array( $this, 'logged_in_check' ),
				'args'                => array(
					'page'     => array(
						'type'    => 'integer',
						'default' => 1,
						'minimum' => 1,
					),
					'per_page' => array(
						'type'    => 'integer',
						'default' => 50,
						'minimum' => 1,
						'maximum' => 100,
					),
				),
			)
		);
	}

	/**
	 * Permission check: admin only.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function admin_check( WP_REST_Request $request ): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET /analytics/overview — dashboard stats.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_overview( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$period   = $request->get_param( 'period' );
		$interval = self::period_to_interval( $period );
		$sessions = "{$wpdb->prefix}ms_watch_sessions";

		// All queries below use $sessions (table name variable) and $interval (hardcoded allowlist value).
		// `started_at` / `last_heartbeat` are stored UTC via current_time('mysql', true);
		// pass the same function's output here as a prepared %s parameter so both
		// sides share a single clock — WordPress-international standard for UTC
		// comparisons (avoids MySQL NOW() session_tz drift and UTC_TIMESTAMP()
		// SQL_MODE sensitivity).
		$now_utc = current_time( 'mysql', true );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		// Only sessions that played: every page view opens one (see played_sql()).
		$played   = SessionManager::played_sql();
		$played_s = SessionManager::played_sql( 's' );
		$viewer   = SessionManager::viewer_sql(); // One viewer: completion is their best, not each page load's.
		$viewer_s = SessionManager::viewer_sql( 's' );

		$total_sessions = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$sessions} WHERE started_at >= DATE_SUB(%s, INTERVAL {$interval}) AND {$played}",
				$now_utc
			)
		);

		// Views: one per viewer per video in the period, however often they
		// play it (Basecamp 10551679560); total_sessions above stays the plays.
		$per_viewer     = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS views, AVG(best) AS avg_completion FROM (
				   SELECT MAX(completion_pct) AS best FROM {$sessions}
				   WHERE started_at >= DATE_SUB(%s, INTERVAL {$interval}) AND {$played}
				   GROUP BY video_id, {$viewer}
				 ) per_viewer",
				$now_utc
			)
		);
		$total_views    = $per_viewer ? (int) $per_viewer->views : 0;
		$avg_completion = $per_viewer ? (float) $per_viewer->avg_completion : 0.0;

		$active_viewers = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT {$viewer}) FROM {$sessions} WHERE is_active = 1 AND last_heartbeat >= DATE_SUB(%s, INTERVAL 5 MINUTE) AND {$played}",
				$now_utc
			)
		);

		// Views per day for the chart: each view on the day of its first play
		// in the period, so the days add up to the Views card. Grouped by
		// site-timezone date, not the UTC `DATE(started_at)` which can place
		// late-evening sessions on the wrong calendar day for non-UTC sites.
		$offset = self::tz_offset();
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $offset is a regex-validated tz string built from wp_timezone().
		$sessions_per_day = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE(CONVERT_TZ(first_play, '+00:00', %s)) AS date, COUNT(*) AS count
				 FROM (
				   SELECT MIN(started_at) AS first_play FROM {$sessions}
				   WHERE started_at >= DATE_SUB(%s, INTERVAL {$interval}) AND {$played}
				   GROUP BY video_id, {$viewer}
				 ) per_viewer
				 GROUP BY DATE(CONVERT_TZ(first_play, '+00:00', %s))
				 ORDER BY date ASC",
				$offset,
				$now_utc,
				$offset
			)
		);

		// Top 5 videos by views (viewers), then plays.
		$top_videos = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT v.video_id, COUNT(*) AS view_count, SUM(v.sessions) AS session_count, AVG(v.best) AS avg_completion, p.post_title
				 FROM (
				   SELECT s.video_id, COUNT(*) AS sessions, MAX(s.completion_pct) AS best
				   FROM {$sessions} s
				   WHERE s.started_at >= DATE_SUB(%s, INTERVAL {$interval}) AND {$played_s}
				   GROUP BY s.video_id, {$viewer_s}
				 ) v
				 INNER JOIN {$wpdb->posts} p ON v.video_id = p.ID AND p.post_status = 'publish'
				 GROUP BY v.video_id, p.post_title
				 ORDER BY view_count DESC, session_count DESC
				 LIMIT 5",
				$now_utc
			)
		);

		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$protected_counts = self::protected_counts();

		return rest_ensure_response(
			array(
				// Ready videos only: published with something that plays.
				'total_videos'      => $protected_counts['total'],
				'total_views'       => $total_views,
				'total_sessions'    => $total_sessions,
				'avg_completion'    => round( $avg_completion, 1 ),
				'active_viewers'    => $active_viewers,
				'sessions_chart'    => self::fill_days( is_array( $sessions_per_day ) ? $sessions_per_day : array(), $interval ),
				'top_videos'        => array_map(
					function ( $row ) {
						return array(
							'video_id'       => (int) $row->video_id,
							'title'          => sanitize_text_field( \MediaShield\Support\Text::plain( (string) $row->post_title ) ),
							'view_count'     => (int) $row->view_count,
							'session_count'  => (int) $row->session_count,
							'avg_completion' => round( (float) $row->avg_completion, 1 ),
						);
					},
					! empty( $top_videos ) ? $top_videos : array()
				),
				'recent_milestones' => self::recent_milestones( $interval, $now_utc ),
				'protection'        => self::protection_summary( $protected_counts, $interval, $now_utc ),
				'first_run'         => self::first_run_state( $protected_counts ),
				'site_timezone'     => wp_timezone_string(),
			)
		);
	}

	/**
	 * One row per day of the period, days without sessions at 0.
	 *
	 * The chart used to receive only the days that had sessions, so a week
	 * whose sessions all fell on one day was a single point, which a line
	 * chart cannot draw: the card looked empty (Basecamp 10530930901).
	 *
	 * @param object[] $rows     Rows of (date Y-m-d in the site timezone, count).
	 * @param string   $interval Period from period_to_interval(), e.g. '7 DAY'.
	 * @return array<int, array{date: string, count: int}>
	 */
	private static function fill_days( array $rows, string $interval ): array {
		$counts = array();
		foreach ( $rows as $row ) {
			$counts[ (string) $row->date ] = (int) $row->count;
		}
		// Same timezone as the CONVERT_TZ() grouping (tz_offset()).
		$today = new \DateTimeImmutable( 'now', wp_timezone() );
		$day   = $today->modify( '-' . max( 0, (int) $interval - 1 ) . ' days' );
		if ( $counts && min( array_keys( $counts ) ) < $day->format( 'Y-m-d' ) ) {
			$day = new \DateTimeImmutable( (string) min( array_keys( $counts ) ), wp_timezone() );
		}
		$out = array();
		while ( $day->format( 'Y-m-d' ) <= $today->format( 'Y-m-d' ) ) {
			$key   = $day->format( 'Y-m-d' );
			$out[] = array(
				'date'  => $key,
				'count' => $counts[ $key ] ?? 0,
			);
			$day   = $day->modify( '+1 day' );
		}
		return $out;
	}

	/**
	 * How many Ready videos are protected (above None), of how many Ready.
	 *
	 * Ready is published with something to play that its platform has not
	 * refused (CPT\VideoStatus): a video with no source, or one removed at
	 * YouTube, is not counted as protected (Basecamp 10545260458); those are
	 * `attention`, for the Dashboard's link to the Videos list. The level is
	 * the video's own or the site default (Protection::resolve_level()),
	 * worked out in one COUNT.
	 *
	 * @return array{protected: int, total: int, attention: int}
	 */
	private static function protected_counts(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One COUNT for the dashboard; core tables, indexed on post_type/status and meta post_id.
		$counts = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT SUM( ns.meta_id IS NULL AND un.meta_id IS NULL ) AS total,
				        SUM( ns.meta_id IS NULL AND un.meta_id IS NULL AND COALESCE( NULLIF( m.meta_value, '' ), %s ) <> 'none' ) AS protected,
				        SUM( ns.meta_id IS NOT NULL OR un.meta_id IS NOT NULL ) AS attention
				 FROM {$wpdb->posts} p
				 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_ms_protection_level'
				 LEFT JOIN {$wpdb->postmeta} ns ON ns.post_id = p.ID AND ns.meta_key = %s
				 LEFT JOIN {$wpdb->postmeta} un ON un.post_id = p.ID AND un.meta_key = %s
				 WHERE p.post_type = 'mediashield_video' AND p.post_status = 'publish'",
				\MediaShield\Player\Protection::default_level(),
				\MediaShield\CPT\VideoStatus::NO_SOURCE,
				\MediaShield\CPT\SourceStatus::META
			)
		);
		return array(
			'protected' => (int) ( $counts->protected ?? 0 ),
			'total'     => (int) ( $counts->total ?? 0 ),
			'attention' => (int) ( $counts->attention ?? 0 ),
		);
	}

	/**
	 * What the dashboard's Protection card shows.
	 *
	 * Videos protected comes from protected_counts(). Alerts and blocked
	 * attempts are recorded by Pro; it fills them through
	 * `mediashield_dashboard_protection`, and they stay null without it.
	 *
	 * @param array  $counts   From protected_counts().
	 * @param string $interval Period from period_to_interval().
	 * @param string $now_utc  The overview's clock.
	 * @return array{protected: int, total: int, alerts: int|null, blocked: int|null}
	 */
	private static function protection_summary( array $counts, string $interval, string $now_utc ): array {
		$summary = $counts + array(
			'alerts'  => null,
			'blocked' => null,
		);

		/**
		 * The dashboard Protection card, before it is sent.
		 *
		 * Pro sets `alerts` (suspicious-activity alerts in the period) and
		 * `blocked` (DevTools attempts the player stopped in the period).
		 *
		 * @since 1.4.3
		 *
		 * @param array  $summary  { protected, total, alerts, blocked }.
		 * @param string $interval SQL interval of the period, e.g. '7 DAY'.
		 * @param string $now_utc  UTC 'Y-m-d H:i:s' the period ends at.
		 */
		return (array) apply_filters( 'mediashield_dashboard_protection', $summary, $interval, $now_utc );
	}

	/**
	 * The four first-run steps and whether each is done, for the Dashboard's
	 * Get started card and the Analytics screens' first-run notice
	 * (Basecamp 10478806397). No sample data: each step is the owner's own.
	 *
	 * - has_video: a Ready video exists.
	 * - has_protected: one plays above None.
	 * - has_embed: a published page or post shows one (the usage index);
	 *   watch_url is that page, for "watch it as a member".
	 * - has_view: someone pressed play (played_sql()). Once true the site has
	 *   real data and the first-run state is not shown anywhere.
	 *
	 * Four indexed reads; the Dashboard's overview passes the counts it
	 * already has.
	 *
	 * @since 1.4.4
	 *
	 * @param array|null $counts protected_counts(), when already read.
	 * @return array{has_video: bool, has_protected: bool, has_embed: bool, has_view: bool, watch_url: string}
	 */
	public static function first_run_state( ?array $counts = null ): array {
		global $wpdb;
		$counts = $counts ?? self::protected_counts();

		// A page load is not a view: played_sql() is fixed SQL written in code, no input.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; existence check.
		$viewed = (bool) $wpdb->get_var( "SELECT 1 FROM {$wpdb->prefix}ms_watch_sessions WHERE " . SessionManager::played_sql() . ' LIMIT 1' );

		// The newest published page that shows a video, from the usage index.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Existence check on the indexed meta_key.
		$page = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->postmeta} m
				 INNER JOIN {$wpdb->posts} p ON p.ID = CAST( m.meta_value AS UNSIGNED )
				 WHERE m.meta_key = %s AND p.post_status = 'publish'
				 ORDER BY p.post_modified_gmt DESC LIMIT 1",
				\MediaShield\CPT\VideoUsage::USED_IN
			)
		);

		return array(
			'has_video'     => $counts['total'] > 0,
			'has_protected' => $counts['protected'] > 0,
			// While the index of older content is still being built, a viewing
			// proves a page shows a video.
			'has_embed'     => $page > 0 || $viewed,
			'has_view'      => $viewed,
			'watch_url'     => $page > 0 ? (string) get_permalink( $page ) : '',
		);
	}

	/**
	 * GET /videos/<id>/stats — per-video analytics.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_video_stats( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		global $wpdb;

		$video_id = (int) $request['id'];
		$sessions = "{$wpdb->prefix}ms_watch_sessions";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$played = SessionManager::played_sql(); // Constant SQL fragment, no input.
		$viewer = SessionManager::viewer_sql(); // Completion is each viewer's best (viewer_sql()).
		$stats  = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
				SUM(sessions) AS total_sessions,
				COUNT(*) AS unique_viewers,
				AVG(best) AS avg_completion,
				SUM(seconds) AS total_watch_time,
				MAX(last_hb) AS last_watched
			 FROM (
			   SELECT COUNT(*) AS sessions, MAX(completion_pct) AS best,
			          SUM(total_seconds) AS seconds, MAX(last_heartbeat) AS last_hb
			   FROM {$sessions}
			   WHERE video_id = %d AND {$played}
			   GROUP BY {$viewer}
			 ) per_viewer",
				$video_id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		if ( ! $stats ) {
			return rest_ensure_response(
				array(
					'total_sessions'   => 0,
					'unique_viewers'   => 0,
					'avg_completion'   => 0,
					'total_watch_time' => 0,
					'last_watched'     => null,
				)
			);
		}

		return rest_ensure_response(
			array(
				'total_sessions'   => (int) $stats->total_sessions,
				'unique_viewers'   => (int) $stats->unique_viewers,
				'avg_completion'   => round( (float) $stats->avg_completion, 1 ),
				'total_watch_time' => (int) $stats->total_watch_time,
				'last_watched'     => self::utc_marked( $stats->last_watched ),
			)
		);
	}

	/**
	 * GET /analytics/milestones — paginated milestone list.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_milestones( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$per_page = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$video_id = $request->get_param( 'video_id' );
		$offset   = ( $page - 1 ) * $per_page;

		$where = '';
		$args  = array();
		if ( $video_id > 0 ) {
			$where  = 'AND m.video_id = %d';
			$args[] = $video_id;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$count_query = "SELECT COUNT(*) FROM {$wpdb->prefix}ms_milestones m WHERE 1=1 {$where}";
		$total       = (int) $wpdb->get_var(
			empty( $args ) ? $count_query : $wpdb->prepare( $count_query, ...$args )
		);

		$list_query = "SELECT m.*, p.post_title AS video_title, u.display_name AS user_name
			 FROM {$wpdb->prefix}ms_milestones m
			 LEFT JOIN {$wpdb->posts} p ON m.video_id = p.ID
			 LEFT JOIN {$wpdb->users} u ON m.user_id = u.ID
			 WHERE 1=1 {$where}
			 ORDER BY m.reached_at DESC
			 LIMIT %d OFFSET %d";
		$query_args = array_merge( $args, array( $per_page, $offset ) );
		$rows       = $wpdb->get_results( $wpdb->prepare( $list_query, ...$query_args ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$items = array_map(
			function ( $row ) {
				return array(
					'id'            => (int) $row->id,
					'video_id'      => (int) $row->video_id,
					'video_title'   => sanitize_text_field( \MediaShield\Support\Text::plain( (string) $row->video_title ) ),
					'user_id'       => (int) $row->user_id,
					'user_name'     => self::viewer_name( (int) $row->user_id, $row->user_name ),
					'milestone_pct' => (int) $row->milestone_pct,
					'reached_at'    => self::utc_marked( $row->reached_at ),
				);
			},
			! empty( $rows ) ? $rows : array()
		);

		$response = rest_ensure_response( $items );
		$response->header( 'X-WP-Total', $total );
		$response->header( 'X-WP-TotalPages', (int) ceil( $total / $per_page ) );

		return $response;
	}

	/**
	 * GET /analytics/users — users with watch history.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_users( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$per_page = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$search   = $request->get_param( 'search' );
		$offset   = ( $page - 1 ) * $per_page;

		$where = '';
		$args  = array();
		if ( ! empty( $search ) ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where  = 'AND (u.display_name LIKE %s OR u.user_email LIKE %s)';
			$args[] = $like;
			$args[] = $like;
		}

		// Only sessions that played: every page view opens one (played_sql()),
		// so a member who scrolled past five videos was "watching" five.
		$played_s = SessionManager::played_sql( 's' ); // Constant SQL fragment, no input.

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
		$count_query = "SELECT COUNT(DISTINCT s.user_id)
			 FROM {$wpdb->prefix}ms_watch_sessions s
			 INNER JOIN {$wpdb->users} u ON s.user_id = u.ID
			 WHERE s.user_id > 0 AND {$played_s} {$where}";
		$total       = (int) $wpdb->get_var(
			empty( $args ) ? $count_query : $wpdb->prepare( $count_query, ...$args )
		);

		// A member's completion is the average of their best on each video,
		// the same number My Videos shows per video (viewer_sql()).
		// watching_now: the Dashboard's Watching now rule (a played viewing,
		// still active, heard from in the last 5 minutes), so Stop playback is
		// offered only to a member it would stop (MSUX-13).
		$list_query = "SELECT v.user_id, u.display_name, u.user_email,
					COUNT(*) AS videos_watched,
					AVG(v.best) AS avg_completion,
					MAX(v.last_hb) AS last_active,
					MAX(v.live) AS watching_now
			 FROM (
			   SELECT s.user_id, s.video_id, MAX(s.completion_pct) AS best, MAX(s.last_heartbeat) AS last_hb,
			          MAX( s.is_active = 1 AND s.last_heartbeat >= DATE_SUB( %s, INTERVAL 5 MINUTE ) ) AS live
			   FROM {$wpdb->prefix}ms_watch_sessions s
			   INNER JOIN {$wpdb->users} u ON s.user_id = u.ID
			   WHERE s.user_id > 0 AND {$played_s} {$where}
			   GROUP BY s.user_id, s.video_id
			 ) v
			 INNER JOIN {$wpdb->users} u ON v.user_id = u.ID
			 GROUP BY v.user_id, u.display_name, u.user_email
			 ORDER BY last_active DESC
			 LIMIT %d OFFSET %d";
		$query_args = array_merge( array( current_time( 'mysql', true ) ), $args, array( $per_page, $offset ) );
		$rows       = $wpdb->get_results( $wpdb->prepare( $list_query, ...$query_args ) );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$items = array_map(
			function ( $row ) {
				return array(
					'user_id'        => (int) $row->user_id,
					'display_name'   => self::viewer_name( (int) $row->user_id, $row->display_name ),
					'email'          => sanitize_email( $row->user_email ),
					'videos_watched' => (int) $row->videos_watched,
					'avg_completion' => round( (float) $row->avg_completion, 1 ),
					'last_active'    => self::utc_marked( $row->last_active ),
					'watching_now'   => (bool) $row->watching_now,
				);
			},
			! empty( $rows ) ? $rows : array()
		);

		$response = rest_ensure_response( $items );
		$response->header( 'X-WP-Total', $total );
		$response->header( 'X-WP-TotalPages', (int) ceil( $total / $per_page ) );

		return $response;
	}

	/**
	 * GET /analytics/users/<id> — single user drill-down.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_user_detail( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$user_id  = (int) $request['user_id'];
		$per_page = min( 100, max( 1, (int) $request['per_page'] ) );
		$page     = max( 1, (int) $request['page'] );
		$table    = "{$wpdb->prefix}ms_watch_sessions";
		$played   = SessionManager::played_sql();    // Only sessions that played (played_sql()).
		$played_s = SessionManager::played_sql( 's' );

		// Paged: a long-time member can have thousands of sessions, and the
		// old fixed LIMIT 100 hid everything older. Served by
		// idx_user_heartbeat (user_id, last_heartbeat).
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table query.
		$counts = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS sessions, COUNT( DISTINCT video_id ) AS videos FROM {$table} WHERE user_id = %d AND {$played}",
				$user_id
			)
		);
		$sessions = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT s.video_id, p.post_title, s.completion_pct, s.total_seconds,
					s.max_position, s.last_heartbeat, s.started_at
			 FROM {$table} s
			 LEFT JOIN {$wpdb->posts} p ON s.video_id = p.ID
			 WHERE s.user_id = %d AND {$played_s}
			 ORDER BY s.last_heartbeat DESC, s.id DESC
			 LIMIT %d OFFSET %d",
				$user_id,
				$per_page,
				( $page - 1 ) * $per_page
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$total = $counts ? (int) $counts->sessions : 0;
		$user  = get_userdata( $user_id );

		$response = rest_ensure_response(
			array(
				'total'          => $total,
				'total_pages'    => (int) max( 1, ceil( $total / $per_page ) ),
				'videos_watched' => $counts ? (int) $counts->videos : 0,
				'user'     => array(
					'id'           => $user_id,
					'display_name' => self::viewer_name( $user_id, $user ? $user->display_name : null ),
					'email'        => $user ? sanitize_email( $user->user_email ) : '',
				),
				// Tags this member got at milestones (MilestoneTracker), once
				// each. Member tags, kept apart from video tags (MSUX-18).
				'milestone_tags' => array_values( array_unique( array_map( 'sanitize_text_field', array_filter( wp_list_pluck( array_filter( (array) get_user_meta( $user_id, '_ms_video_tags', true ), 'is_array' ), 'tag' ) ) ) ) ),
				'sessions' => array_map(
					function ( $row ) {
						return array(
							'video_id'       => (int) $row->video_id,
							'title'          => sanitize_text_field( \MediaShield\Support\Text::plain( (string) $row->post_title ) ),
							'completion_pct' => round( (float) $row->completion_pct, 1 ),
							'total_seconds'  => (int) $row->total_seconds,
							'max_position'   => (float) $row->max_position,
							'last_watched'   => self::utc_marked( $row->last_heartbeat ),
							'started_at'     => self::utc_marked( $row->started_at ),
						);
					},
					! empty( $sessions ) ? $sessions : array()
				),
			)
		);
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $total / $per_page ) ) );

		return $response;
	}

	/**
	 * Permission check: user must be logged in.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function logged_in_check( WP_REST_Request $request ): bool {
		return is_user_logged_in();
	}

	/**
	 * GET /analytics/my-videos — current user's watch history, one page.
	 *
	 * Paged like the My Videos block (Basecamp 10554261167): ?page= and
	 * ?per_page= (default 50, at most 100), the total in X-WP-Total and
	 * X-WP-TotalPages. The body stays a plain list of videos.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_my_videos( WP_REST_Request $request ): WP_REST_Response {
		global $wpdb;

		$user_id  = get_current_user_id();
		$per_page = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
		$page     = max( 1, (int) $request->get_param( 'page' ) );
		$sessions = "{$wpdb->prefix}ms_watch_sessions";
		$played_s = SessionManager::played_sql( 's' ); // Only videos the member played (played_sql()).
		$grouped  = "SELECT s.video_id, p.post_title,
						MAX( s.completion_pct ) AS completion_pct,
						MAX( s.max_position ) AS max_position,
						SUM( s.total_seconds ) AS total_seconds,
						MAX( s.last_heartbeat ) AS last_watched
				 FROM {$sessions} s
				 INNER JOIN {$wpdb->posts} p ON s.video_id = p.ID AND p.post_type = 'mediashield_video' AND p.post_status = 'publish'
				 WHERE s.user_id = %d AND {$played_s}
				 GROUP BY s.video_id";

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Custom table; $grouped holds only table names and played_sql(). Served by idx_user.
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM ( {$grouped} ) t", $user_id ) );
		$rows  = $total ? $wpdb->get_results(
			$wpdb->prepare(
				"{$grouped} ORDER BY last_watched DESC, s.video_id DESC LIMIT %d OFFSET %d",
				$user_id,
				$per_page,
				( $page - 1 ) * $per_page
			)
		) : array();
		// phpcs:enable

		$items = array_map(
			function ( $row ) {
				$thumbnail_url = \MediaShield\CPT\Thumbnail::poster_url( (int) $row->video_id, 'medium' );

				return array(
					'video_id'       => (int) $row->video_id,
					'title'          => sanitize_text_field( \MediaShield\Support\Text::plain( (string) $row->post_title ) ),
					'thumbnail_url'  => $thumbnail_url ? esc_url( $thumbnail_url ) : '',
					'completion_pct' => round( (float) $row->completion_pct, 1 ),
					'max_position'   => (float) $row->max_position,
					'total_seconds'  => (int) $row->total_seconds,
					'last_watched'   => self::utc_marked( $row->last_watched ),
				);
			},
			! empty( $rows ) ? $rows : array()
		);

		$response = rest_ensure_response( $items );
		$response->header( 'X-WP-Total', (string) $total );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $total / $per_page ) ) );
		return $response;
	}

	/**
	 * Convert period string to SQL INTERVAL.
	 *
	 * @param string $period Period string (today, 7d, 30d, 90d).
	 * @return string SQL INTERVAL value.
	 */
	private static function period_to_interval( string $period ): string {
		return match ( $period ) {
			'today' => '1 DAY',
			'7d'    => '7 DAY',
			'30d'   => '30 DAY',
			'90d'   => '90 DAY',
			default => '7 DAY',
		};
	}

	/**
	 * Site timezone offset string for use with MySQL CONVERT_TZ(), e.g. `+05:30`.
	 *
	 * The watch-session tables store UTC timestamps via `current_time('mysql', true)`,
	 * but the dashboard renders dates in the site owner's timezone — using
	 * `wp_timezone()` here keeps the conversion DST-aware.
	 */
	private static function tz_offset(): string {
		$offset = wp_timezone()->getOffset( new \DateTime( 'now', new \DateTimeZone( 'UTC' ) ) );
		$sign   = $offset < 0 ? '-' : '+';
		$abs    = abs( $offset );
		return sprintf( '%s%02d:%02d', $sign, intdiv( $abs, HOUR_IN_SECONDS ), intdiv( $abs % HOUR_IN_SECONDS, MINUTE_IN_SECONDS ) );
	}

	/**
	 * Convert a stored UTC datetime string to a site-timezone display string
	 * using `wp_date()` so the format honours the WP date/time settings.
	 *
	 * @param string $utc_datetime MySQL datetime string in UTC.
	 * @param string $format       PHP date format, defaults to combined site format.
	 * @return string Formatted, or empty string if the input was empty.
	 */
	/**
	 * Mark a stored UTC datetime string so JavaScript parses it as UTC.
	 *
	 * The watch-session + milestone tables store timestamps in UTC via
	 * `current_time('mysql', true)` (e.g. `2026-05-21 10:00:00`). That string
	 * carries no timezone indicator, so the browser's `new Date()` interprets it
	 * as *local* time, producing an offset equal to the site's UTC offset in any
	 * relative-time ("5h ago") display. Appending ` UTC` makes the instant
	 * unambiguous while preserving the millisecond precision that the admin
	 * `timeAgo()` helpers rely on (unlike a pre-formatted site-tz string, which
	 * would round to the minute and break relative math).
	 *
	 * @param string|null $utc_datetime MySQL datetime string in UTC, or null/empty.
	 * @return string|null Same instant suffixed with ' UTC', or the original null/empty value.
	 */
	private static function utc_marked( ?string $utc_datetime ): ?string {
		if ( null === $utc_datetime || '' === $utc_datetime ) {
			return $utc_datetime;
		}
		return $utc_datetime . ' UTC';
	}

	/**
	 * The name every analytics screen shows for a viewer: their display name,
	 * "Deleted member" once the account is gone (their history stays), or
	 * "Guest" for a logged-out viewer. One rule, so the Dashboard, Milestones
	 * and Students never disagree (Basecamp 10611723293).
	 *
	 * @param int         $user_id      Viewer id; 0 for a guest.
	 * @param string|null $display_name The users table name, null when the account is gone.
	 * @return string Plain text.
	 */
	private static function viewer_name( int $user_id, ?string $display_name ): string {
		if ( null !== $display_name ) {
			return sanitize_text_field( \MediaShield\Support\Text::plain( $display_name ) );
		}
		return $user_id > 0 ? __( 'Deleted member', 'mediashield' ) : __( 'Guest', 'mediashield' );
	}

	/**
	 * A UTC datetime shown in the site's timezone.
	 *
	 * @param string $utc_datetime MySQL datetime in UTC.
	 * @param string $format       Optional date format.
	 * @return string
	 */
	private static function local_datetime( string $utc_datetime, string $format = '' ): string {
		if ( '' === $utc_datetime ) {
			return '';
		}
		if ( '' === $format ) {
			$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		}
		return \MediaShield\Support\Time::date_label( $utc_datetime, '', $format );
	}

	/**
	 * Recent milestone events for the dashboard activity feed.
	 *
	 * One row per viewer and video with the furthest milestone reached, so the
	 * UI can show "<user> - finished / reached 50%" on <video> with a
	 * site-timezone timestamp.
	 *
	 * @param string $interval SQL INTERVAL value (e.g. '7 DAY') — hardcoded allowlist
	 *                         from period_to_interval(); safe to interpolate.
	 * @param string $now_utc  UTC datetime string from current_time('mysql', true) so
	 *                         every overview widget shares one clock.
	 * @param int    $limit    Max rows to return.
	 * @return array<int, array<string, mixed>>
	 */
	private static function recent_milestones( string $interval, string $now_utc, int $limit = 10 ): array {
		global $wpdb;

		$milestones = "{$wpdb->prefix}ms_milestones";
		$sessions   = "{$wpdb->prefix}ms_watch_sessions";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Custom analytics tables joined with core posts; aggregated read-only feed for the admin dashboard. $interval is a hardcoded-allowlist value from period_to_interval().
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// One row per viewer and video: the furthest milestone they
				// reached and when, so one viewer finishing one video is one
				// line ("finished"), not four (Basecamp 10530930901).
				"SELECT MAX(m.id) AS id, m.video_id, m.user_id, MAX(m.milestone_pct) AS milestone_pct, MAX(m.reached_at) AS reached_at,
				        p.post_title AS video_title,
				        u.display_name AS user_name
				 FROM {$milestones} m
				 INNER JOIN {$wpdb->posts} p ON m.video_id = p.ID AND p.post_status = 'publish'
				 LEFT JOIN {$wpdb->users} u ON m.user_id = u.ID
				 WHERE m.reached_at >= DATE_SUB(%s, INTERVAL {$interval})
				 GROUP BY m.video_id, m.user_id, p.post_title, u.display_name
				 ORDER BY reached_at DESC
				 LIMIT %d",
				$now_utc,
				$limit
			)
		);

		return array_map(
			static function ( $row ): array {
				return array(
					'id'             => (int) $row->id,
					'video_id'       => (int) $row->video_id,
					'video_title'    => sanitize_text_field( \MediaShield\Support\Text::plain( (string) $row->video_title ) ),
					'user_id'        => (int) $row->user_id,
					'user_name'      => self::viewer_name( (int) $row->user_id, $row->user_name ),
					'milestone_pct'  => (int) $row->milestone_pct,
					'reached_at'     => (string) $row->reached_at, // raw UTC for clients that prefer ISO
					'reached_at_fmt' => self::local_datetime( (string) $row->reached_at ),
				);
			},
			is_array( $rows ) ? $rows : array()
		);
	}
}
