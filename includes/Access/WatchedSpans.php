<?php
/**
 * How much of a video a member has actually watched.
 *
 * @package MediaShield\Access
 */

namespace MediaShield\Access;

use MediaShield\Upload\UploadManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The parts of each video a member has really played, merged.
 *
 * Answers "what share of this video has this member watched?" by time spent
 * watching, not by the furthest point reached: dragging the scrubber to the
 * end earns nothing, and watching the first minute twice counts once
 * (owner decision on Basecamp 10530930729). The player reports the stretches
 * it played since its last heartbeat; each report is checked against the
 * wall-clock time since the previous one (at most 2x speed plus a little
 * slack), so a forged report cannot claim more than was possible to watch.
 *
 * The same entry keeps where the member last stopped (`p`), the place the
 * player was at in its latest report, so the resume offer returns them to
 * that exact point even after rewinding, as YouTube and Netflix do (owner
 * decision on Basecamp 10531602227).
 *
 * Stored per member in one user-meta row, `_ms_watched_spans`, an array keyed
 * by video ID: `[ 's' => [ [start, end], ... ], 't' => last report time,
 * 'p' => stop position, 'd' => longest length the player reported ]`. No new table. Exported and removed with the
 * member's other MediaShield data (privacy exporter and eraser, uninstall).
 *
 * Shown inside a lesson (a context such as `learnomy_lesson:42`, carried in
 * the session token), each report is also kept under `<video>@<context>`:
 * two lessons playing one video are two lessons, so watching one does not
 * complete the other. The video's own entry keeps everything (My Videos,
 * standalone embeds). A lesson with no entry yet reads what was recorded
 * before contexts existed (`o`, kept once on the video's entry), so an
 * update resets nobody.
 *
 * For milestones (25/50/75/100) read `ms_milestones`; for the furthest point,
 * `ms_watch_sessions.max_position`; for where to resume, stop().
 *
 * @since 1.4.3
 */
class WatchedSpans {

	/**
	 * User-meta key.
	 */
	public const META_KEY = '_ms_watched_spans';

	/**
	 * Most lesson (context) entries one member keeps per video, oldest dropped
	 * first: a backstop under the context allowlist (Basecamp 10571128863).
	 */
	public const MAX_CONTEXTS = 50;

	/**
	 * Video meta: the lengths players reported, [ user_id => seconds ], from
	 * at most MEASURED_MEMBERS members.
	 *
	 * The share's length when the video has no Duration is their median
	 * (measured()). Kept on the video, not the member, so a member cannot
	 * shrink their own to fake 100% (Free review #9); a median, so one
	 * member cannot stretch it and hold every member at 0% (re-review).
	 * Changing the video's source forgets it (forget_length()).
	 */
	// shortcut: the first reporters set the length. A member who tampers with
	// their player can make a video with no stored Duration look shorter (so
	// the rule is met sooner) until honest reports outnumber theirs, or lock
	// it with several accounts. A stored Duration is always used instead:
	// Vimeo and Wistia fill it on save (SourceStatus::fill_duration()), Pro
	// fills Bunny's (BunnyEncodeStatus), and while a watch rule uses a video
	// with none, the edit screen and the Videos list ask the owner for it
	// (VideoStatus::needs_length()).
	public const MEASURED = '_ms_measured_duration';

	/**
	 * Members whose reported length is kept.
	 */
	private const MEASURED_MEMBERS = 5;

	/**
	 * Longest length believed, in seconds (24 hours).
	 */
	private const MAX_LENGTH = 86400;

	/**
	 * With this many lengths kept, a report above FAR_ABOVE times their
	 * median is not believed.
	 */
	private const MEDIAN_FROM = 3;

	/**
	 * See MEDIAN_FROM.
	 */
	private const FAR_ABOVE = 2;

	/**
	 * Forget the measured length when the video's source changes.
	 */
	public static function register(): void {
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( __CLASS__, 'forget_length' ), 10, 3 );
		}
	}

	/**
	 * A new link or file is a new length: drop the lengths measured for the
	 * old one (an owner swapping in a shorter video would otherwise hold
	 * every member below the rule).
	 *
	 * @param int    $meta_id  Meta ID.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 */
	public static function forget_length( $meta_id, $post_id, $meta_key ): void {
		if ( in_array( $meta_key, \MediaShield\CPT\VideoStatus::SOURCE_KEYS, true ) && 'mediashield_video' === get_post_type( (int) $post_id ) ) {
			delete_post_meta( (int) $post_id, self::MEASURED );
		}
	}

	/**
	 * Fastest playback the player offers.
	 */
	private const MAX_RATE = 2.0;

	/**
	 * Seconds of slack per report (timer jitter, a report landing late).
	 */
	private const SLACK = 3.0;

	/**
	 * Most spans kept per video once merged; the shortest gaps close first.
	 */
	private const MAX_SPANS = 40;

	/**
	 * Seconds a writer waits for another request's write to this member's
	 * record to finish.
	 */
	private const LOCK_WAIT = 2;

	/**
	 * Note that a session started, so the first report is measured from now.
	 *
	 * @param int $user_id  Member.
	 * @param int $video_id Video CPT post ID.
	 */
	public static function start( int $user_id, int $video_id, string $context = '' ): void {
		if ( $user_id <= 0 || $video_id <= 0 ) {
			return;
		}
		self::locked(
			$user_id,
			static function ( array $all ) use ( $user_id, $video_id, $context ): void {
				foreach ( self::keys( $all, $video_id, $context ) as $key => $entry ) {
					$entry['t']  = time();
					$all[ $key ] = $entry;
				}
				self::cap_contexts( $all, $video_id );
				update_user_meta( $user_id, self::META_KEY, $all );
			}
		);
	}

	/**
	 * Add the stretches the player says it played since its last report, and
	 * note where the player is now.
	 *
	 * A position of 0 is not stored as the stop: a page view that never
	 * played reports 0, and it must not erase the place from the last viewing.
	 *
	 * @param int   $user_id  Member.
	 * @param int   $video_id Video CPT post ID.
	 * @param array $spans    [ [start, end], ... ] in seconds of the video.
	 * @param float $duration Video length in seconds, 0 when unknown.
	 * @param float  $position Where the player is now, in seconds; 0 leaves the stop as it was.
	 * @param string $context  Where it plays ("learnomy_lesson:42"), '' for the video alone.
	 * @return float Seconds accepted from this report (0 when refused), for the video's own entry.
	 */
	public static function record( int $user_id, int $video_id, array $spans, float $duration = 0.0, float $position = 0.0, string $context = '' ): float {
		if ( $user_id <= 0 || $video_id <= 0 ) {
			return 0.0;
		}
		return self::locked(
			$user_id,
			static function ( array $all ) use ( $user_id, $video_id, $spans, $duration, $position, $context ): float {
				$accepted = 0.0;
				foreach ( self::keys( $all, $video_id, $context ) as $key => $entry ) {
					$all[ $key ] = $entry;
					$got         = self::add_report( $user_id, $video_id, $key, $all, $spans, $duration, $position );
					$accepted    = (string) $key === (string) $video_id ? $got : $accepted;
				}
				self::cap_contexts( $all, $video_id );
				// One write for the video's entry and the lesson's: this is the hottest write (every heartbeat).
				update_user_meta( $user_id, self::META_KEY, $all );
				return $accepted;
			}
		);
	}

	/**
	 * The entries one report goes to: the video's own and, with a context, the
	 * context's, each ready to write (a new context entry starts from what was
	 * recorded before contexts existed; the video's entry keeps that once as `o`).
	 *
	 * @param array  $all      Every record.
	 * @param int    $video_id Video CPT post ID.
	 * @param string $context  "type:id" or ''.
	 * @return array<string|int, array> key => entry.
	 */
	private static function keys( array $all, int $video_id, string $context ): array {
		$own = $all[ $video_id ] ?? array( 's' => array() );
		if ( '' === $context ) {
			return array( $video_id => $own );
		}
		$key = $video_id . '@' . $context;
		$ctx = $all[ $key ] ?? self::before_contexts( $all, $video_id );
		if ( empty( $own['x'] ) ) {
			$own['x'] = 1;
			$own['o'] = array_intersect_key( $own, array_flip( array( 's', 'p', 'd' ) ) );
		}
		return array(
			$video_id => $own,
			$key      => $ctx,
		);
	}

	/**
	 * Keep at most MAX_CONTEXTS context entries for this video, dropping the
	 * ones reported to longest ago.
	 *
	 * @param array $all      Every record, changed in place.
	 * @param int   $video_id Video CPT post ID.
	 */
	private static function cap_contexts( array &$all, int $video_id ): void {
		$prefix = $video_id . '@';
		$times  = array();
		foreach ( $all as $key => $entry ) {
			if ( 0 === strpos( (string) $key, $prefix ) ) {
				$times[ $key ] = (int) ( $entry['t'] ?? 0 );
			}
		}
		if ( count( $times ) <= self::MAX_CONTEXTS ) {
			return;
		}
		asort( $times );
		foreach ( array_slice( array_keys( $times ), 0, count( $times ) - self::MAX_CONTEXTS ) as $key ) {
			unset( $all[ $key ] );
		}
	}

	/**
	 * What this member watched of the video before any context was recorded:
	 * the snapshot `o`, or the whole entry when no context has written yet.
	 *
	 * @param array $all      Every record.
	 * @param int   $video_id Video CPT post ID.
	 * @return array Entry with `s` (and `p`, `d` when known).
	 */
	private static function before_contexts( array $all, int $video_id ): array {
		$own = $all[ $video_id ] ?? array();
		$old = ! empty( $own['x'] ) ? (array) ( $own['o'] ?? array() ) : $own;
		return array_intersect_key( $old, array_flip( array( 's', 'p', 'd' ) ) ) + array( 's' => array() );
	}

	/**
	 * The entry a reader uses: the context's when given (falling back to what
	 * was recorded before contexts existed), else the video's own.
	 *
	 * @param int    $user_id  Member.
	 * @param int    $video_id Video CPT post ID.
	 * @param string $context  "type:id" or ''.
	 * @return array
	 */
	private static function entry( int $user_id, int $video_id, string $context ): array {
		$all = self::all( $user_id );
		if ( '' === $context ) {
			return (array) ( $all[ $video_id ] ?? array() );
		}
		return (array) ( $all[ $video_id . '@' . $context ] ?? self::before_contexts( $all, $video_id ) );
	}

	/**
	 * Add one report to one entry of the member's record (record() saves it, under the lock).
	 *
	 * @param int   $user_id  Member.
	 * @param int   $video_id Video CPT post ID.
	 * @param string|int $key  Entry key: the video ID, or "<video>@<context>".
	 * @param array      $all  Every video's record, read under the lock; the entry is updated in place.
	 * @param array $spans    [ [start, end], ... ] in seconds of the video.
	 * @param float $duration Video length in seconds, 0 when unknown.
	 * @param float $position Where the player is now, in seconds.
	 * @return float Seconds accepted from this report.
	 */
	private static function add_report( int $user_id, int $video_id, $key, array &$all, array $spans, float $duration, float $position ): float {
		$entry = $all[ $key ] ?? array( 's' => array() );
		$now   = time();
		$since = isset( $entry['t'] ) ? max( 0, $now - (int) $entry['t'] ) : 0;

		$clean = array();
		$total = 0.0;
		foreach ( $spans as $span ) {
			if ( ! is_array( $span ) || count( $span ) < 2 ) {
				continue;
			}
			$a = max( 0.0, (float) reset( $span ) );
			$b = max( 0.0, (float) end( $span ) );
			if ( $duration > 0 ) {
				$a = min( $a, $duration );
				$b = min( $b, $duration );
			}
			if ( $b <= $a ) {
				continue;
			}
			$clean[] = array( $a, $b );
			$total  += $b - $a;
		}

		$entry['t'] = $now;
		// The length the player measures, for a video whose Duration field
		// was left at 0 (a pasted URL): the longest one reported, so a later
		// short report never shrinks it (percent()).
		if ( $duration > 0 ) {
			$entry['d'] = max( (float) ( $entry['d'] ?? 0 ), round( $duration, 1 ) );
			if ( (string) $key === (string) $video_id ) {
				self::note_length( $user_id, $video_id, $duration );
			}
		}
		if ( $position > 0 ) {
			$entry['p'] = round( $duration > 0 ? min( $position, $duration ) : $position, 1 );
		}
		// More video than could have played since the last report: refuse it all.
		$accepted = ( $clean && $total <= $since * self::MAX_RATE + self::SLACK ) ? $total : 0.0;
		if ( $accepted > 0 ) {
			$entry['s'] = self::merge( array_merge( (array) ( $entry['s'] ?? array() ), $clean ) );
		}
		$all[ $key ] = $entry;

		return $accepted;
	}

	/**
	 * Where the member last stopped in this video: the position of the
	 * player's latest report, rewinds included.
	 *
	 * Answers the resume offer. Not the furthest point (that is
	 * `ms_watch_sessions.max_position`) and not time watched (seconds()).
	 * The player still offers it only from 10 s and before 95% of the video.
	 *
	 * @param int    $user_id  Member.
	 * @param int    $video_id Video CPT post ID.
	 * @param string $context  "type:id" for one lesson's stop, '' for the video's.
	 * @return float|null Seconds; null when no stop was recorded (a viewing from before 1.4.3).
	 */
	public static function stop( int $user_id, int $video_id, string $context = '' ): ?float {
		$entry = self::entry( $user_id, $video_id, $context );
		return isset( $entry['p'] ) ? (float) $entry['p'] : null;
	}

	/**
	 * Seconds of the video watched at least once.
	 *
	 * @param int    $user_id  Member.
	 * @param int    $video_id Video CPT post ID.
	 * @param string $context  "type:id" for one lesson, '' for the video.
	 * @return float
	 */
	public static function seconds( int $user_id, int $video_id, string $context = '' ): float {
		$total = 0.0;
		foreach ( (array) ( self::entry( $user_id, $video_id, $context )['s'] ?? array() ) as $span ) {
			$total += (float) $span[1] - (float) $span[0];
		}
		return $total;
	}

	/**
	 * Share of the video watched, as a whole percent (0-100).
	 *
	 * @param int   $user_id  Member.
	 * @param int   $video_id Video CPT post ID.
	 * The length is the one given, else the video's Duration field, else the
	 * length the viewers' players measured (measured()): most videos added by pasting a
	 * URL keep Duration 0, and with no length the share stayed 0% for ever,
	 * so a "Require X% watched" lesson could never be completed.
	 *
	 * @param float  $duration Video length in seconds; 0 reads it from the video.
	 * @param string $context  "type:id" for one lesson's share, '' for the video's.
	 * @return int
	 */
	public static function percent( int $user_id, int $video_id, float $duration = 0.0, string $context = '' ): int {
		$duration = $duration > 0 ? $duration : (float) get_post_meta( $video_id, '_ms_duration', true );
		if ( $duration <= 0 ) {
			$duration = self::measured_length( $user_id, $video_id );
		}
		if ( $duration <= 0 ) {
			return 0;
		}
		// The one end rule (the last frame of a whole-second length is 100%).
		return (int) floor( SessionManager::completion( self::seconds( $user_id, $video_id, $context ), $duration ) );
	}

	/**
	 * Keep the length this member's player reported for this video.
	 *
	 * Lengths from at most MEASURED_MEMBERS members; a length over
	 * MAX_LENGTH, or far above the median of MEDIAN_FROM or more, is not
	 * believed. A member's own length only rises; written only when it does.
	 *
	 * @param int   $user_id  Member.
	 * @param int   $video_id Video CPT post ID.
	 * @param float $duration Length the player reported, in seconds.
	 */
	private static function note_length( int $user_id, int $video_id, float $duration ): void {
		$duration = round( $duration, 1 );
		if ( $user_id <= 0 || $duration <= 0 || $duration > self::MAX_LENGTH ) {
			return;
		}
		$lengths = self::lengths( $video_id );
		// A member's own length only rises, so they cannot shrink it to
		// reach the rule sooner.
		if ( isset( $lengths[ $user_id ] ) && $duration <= $lengths[ $user_id ] ) {
			return;
		}
		if ( ! isset( $lengths[ $user_id ] ) && count( $lengths ) >= self::MEASURED_MEMBERS ) {
			return;
		}
		if ( count( $lengths ) >= self::MEDIAN_FROM && $duration > self::FAR_ABOVE * self::median( $lengths ) ) {
			return;
		}
		$lengths[ $user_id ] = $duration;
		update_post_meta( $video_id, self::MEASURED, $lengths );
	}

	/**
	 * The video's measured length: the median of the lengths kept (the lower
	 * middle one of an even count, so two members cannot outvote one).
	 *
	 * @param int $video_id Video CPT post ID.
	 * @return float Seconds, 0 when never measured.
	 */
	public static function measured( int $video_id ): float {
		$lengths = self::lengths( $video_id );
		return $lengths ? self::median( $lengths ) : 0.0;
	}

	/**
	 * The kept lengths, [ user_id => seconds ].
	 *
	 * @param int $video_id Video CPT post ID.
	 * @return array<int, float>
	 */
	private static function lengths( int $video_id ): array {
		$lengths = get_post_meta( $video_id, self::MEASURED, true );
		return is_array( $lengths ) ? array_map( 'floatval', $lengths ) : array();
	}

	/**
	 * Lower median of a non-empty list.
	 *
	 * @param array<int, float> $lengths Lengths.
	 * @return float
	 */
	private static function median( array $lengths ): float {
		$sorted = array_values( $lengths );
		sort( $sorted );
		return (float) $sorted[ (int) floor( ( count( $sorted ) - 1 ) / 2 ) ];
	}

	/**
	 * The length for this member's share: the video's measured length. A
	 * video measured only before 1.4.4 kept the length on the member ('d'):
	 * that seeds the video, under the same rules as a report.
	 *
	 * @param int $user_id  Member.
	 * @param int $video_id Video CPT post ID.
	 * @return float Seconds, 0 when never measured.
	 */
	private static function measured_length( int $user_id, int $video_id ): float {
		$measured = self::measured( $video_id );
		if ( $measured > 0 ) {
			return $measured;
		}
		$own = (float) ( self::all( $user_id )[ $video_id ]['d'] ?? 0 );
		if ( $own > 0 ) {
			self::note_length( $user_id, $video_id, $own );
		}
		return self::measured( $video_id );
	}

	/**
	 * Sort and join overlapping or touching spans; keep at most MAX_SPANS.
	 *
	 * @param array $spans [ [start, end], ... ].
	 * @return array
	 */
	public static function merge( array $spans ): array {
		usort(
			$spans,
			static function ( $x, $y ) {
				return $x[0] <=> $y[0];
			}
		);
		$out = array();
		foreach ( $spans as $span ) {
			$last = count( $out ) - 1;
			if ( $last >= 0 && $span[0] <= $out[ $last ][1] + 1 ) {
				$out[ $last ][1] = max( $out[ $last ][1], $span[1] );
			} else {
				$out[] = array( round( (float) $span[0], 1 ), round( (float) $span[1], 1 ) );
			}
		}
		// Too many fragments: close the smallest gaps, which only ever rounds
		// a little unwatched time in, never a long skip.
		$n = count( $out );
		while ( $n > self::MAX_SPANS ) {
			$best = 1;
			for ( $i = 2; $i < $n; $i++ ) {
				if ( $out[ $i ][0] - $out[ $i - 1 ][1] < $out[ $best ][0] - $out[ $best - 1 ][1] ) {
					$best = $i;
				}
			}
			$out[ $best - 1 ][1] = $out[ $best ][1];
			array_splice( $out, $best, 1 );
			--$n;
		}
		return $out;
	}

	/**
	 * Run one read-modify-write of a member's record with no other writer in between.
	 *
	 * Every player on a page heartbeats, so two requests for one member often
	 * land in the same second. Each read the one user-meta row, changed its
	 * own video and wrote the whole row back, and the later write dropped the
	 * earlier one's spans. A MySQL named lock per member serialises the
	 * writers, and the record is read from the database (not this request's
	 * object cache) once the lock is held, so each writer starts from the
	 * last one's result. If the lock is not free within LOCK_WAIT seconds the
	 * write still goes ahead on the fresh read: a slow database must not cost
	 * the member the report.
	 *
	 * @param int      $user_id Member.
	 * @param callable $change  Receives the fresh record, writes it, returns the result.
	 * @return mixed What $change returns.
	 */
	private static function locked( int $user_id, callable $change ) {
		$name = self::lock_name( $user_id );
		$held = UploadManager::acquire_lock( $name, self::LOCK_WAIT );

		try {
			wp_cache_delete( $user_id, 'user_meta' );
			return $change( self::all( $user_id ) );
		} finally {
			if ( $held ) {
				UploadManager::release_lock( $name );
			}
		}
	}

	/**
	 * The MySQL named lock a writer of this member's record holds.
	 *
	 * Named locks are server-wide, so the name carries the database and the
	 * user table prefix as well as the member (UploadManager::scoped_lock_name()).
	 *
	 * @param int $user_id Member.
	 * @return string
	 */
	public static function lock_name( int $user_id ): string {
		return UploadManager::scoped_lock_name( 'ms_spans_' . $user_id );
	}

	/**
	 * Every video's record for a member.
	 *
	 * @param int $user_id Member.
	 * @return array
	 */
	private static function all( int $user_id ): array {
		$all = get_user_meta( $user_id, self::META_KEY, true );
		return is_array( $all ) ? $all : array();
	}
}
