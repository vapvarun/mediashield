<?php
/**
 * Signed, short-lived embed links.
 *
 * WHY THESE ARE SIGNED RATHER THAN COOKIE-AUTHENTICATED
 *
 * The consumer is a native mobile app rendering the player in a web frame. That
 * frame carries no WordPress session, so a normal logged-in page would render
 * the login gate instead of the video. The token therefore IS the credential:
 * it names the video, the viewer it was minted for, and the moment it stops
 * working.
 *
 * The token is not the authorisation, though. `AccessControl::can_watch()` runs
 * again when the page renders, for the user named in the token — so a viewer
 * whose access was revoked in the fifteen minutes since the link was minted is
 * refused, and a token cannot outlive the permission it was issued under. The
 * signature answers "who is this for", the access check answers "may they still
 * watch".
 *
 * @package MediaShield
 * @since   1.3.0
 */

namespace MediaShield\Embed;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and verifies signed embed URLs.
 */
class EmbedLink {

	/**
	 * Query var carrying the token on the front end.
	 */
	public const QUERY_VAR = 'mediashield_embed';

	/**
	 * How long a link stays valid, in seconds.
	 *
	 * Deliberately short. A consumer is expected to ask for a link at playback
	 * time rather than store one: a cached link is a link that outlives the
	 * reason it was issued.
	 */
	public const TTL = 900;

	/**
	 * What a token is for. An embed token opens the player page and speaks for
	 * the page's player calls; a stream token only serves media ranges. Each is
	 * signed for its own purpose, so one is never accepted as the other.
	 */
	public const PURPOSE_EMBED  = 'embed';
	public const PURPOSE_STREAM = 'stream';

	/**
	 * Mint a link for one viewer and one video.
	 *
	 * @param int $video_id Video CPT post ID.
	 * @param int $user_id  The viewer this link is for. 0 for a guest.
	 * @param int $ttl      Lifetime in seconds. Defaults to self::TTL.
	 * @return string Absolute URL, or '' when the video cannot be embedded.
	 */
	public static function url( int $video_id, int $user_id = 0, int $ttl = 0 ): string {
		$video = get_post( $video_id );

		// Never advertise a URL for something that is not there. A consumer can
		// then tell "this lesson has no video" from "here is a link that fails",
		// which is the difference between a clear empty state and a broken one.
		if ( ! $video || 'mediashield_video' !== $video->post_type || 'publish' !== $video->post_status ) {
			return '';
		}

		$ttl    = $ttl > 0 ? $ttl : self::TTL;
		$issued = time();
		$token  = self::sign_embed( $video_id, $user_id, $issued, $issued + $ttl );

		/**
		 * Filter a minted embed URL.
		 *
		 * @since 1.3.0
		 *
		 * @param string $url      The embed URL.
		 * @param int    $video_id Video CPT post ID.
		 * @param int    $user_id  Viewer the link was minted for.
		 */
		return (string) apply_filters(
			'mediashield_embed_url',
			add_query_arg( self::QUERY_VAR, $token, home_url( '/' ) ),
			$video_id,
			$user_id
		);
	}

	/**
	 * How long a media-streaming token stays valid, in seconds.
	 *
	 * Longer than TTL on purpose. An embed link is redeemed once, immediately,
	 * for a page; a stream token is attached to a <video> element and re-sent on
	 * every range request for as long as someone is watching - including after
	 * they pause and come back. Reusing the fifteen-minute embed TTL would stop
	 * a long lesson mid-play and, worse, break seeking backwards in one already
	 * watched.
	 *
	 * The window is not the security boundary. The token names one viewer and
	 * one video, and AccessControl::can_watch() runs again on every request, so
	 * a revoked viewer is refused on their next range request no matter how long
	 * the token still has to run.
	 */
	public const STREAM_TTL = 6 * HOUR_IN_SECONDS;

	/**
	 * Mint a bare token (no URL) for one viewer and one video.
	 *
	 * Exists for consumers that need to carry the credential in a query
	 * parameter of their own - the streaming endpoint attaches it to a media
	 * URL, which cannot send an X-WP-Nonce header the way apiFetch does.
	 *
	 * @since 1.3.0
	 *
	 * @param int $video_id Video CPT post ID.
	 * @param int $user_id  The viewer this token is for. 0 for a guest.
	 * @param int $ttl      Lifetime in seconds. Defaults to self::TTL.
	 * @return string Signed token.
	 */
	public static function token( int $video_id, int $user_id = 0, int $ttl = 0 ): string {
		$ttl = $ttl > 0 ? $ttl : self::TTL;

		return self::sign( $video_id, $user_id, time() + $ttl );
	}

	/**
	 * Read a token back, if it is intact, in date and signed for $purpose.
	 *
	 * Stream tokens are video.user.expires.sig (the 1.3.0 format, unchanged).
	 * Embed tokens (1.4.7) are video.user.issued.expires.sig, signed with the
	 * purpose and the mint time: the purpose keeps the two apart, the mint
	 * time lets Viewers > Stop playback refuse a link minted before the stop
	 * whatever its lifetime (My Videos mints twelve-hour links).
	 *
	 * @param string $token   Raw token.
	 * @param string $purpose self::PURPOSE_STREAM (default) or self::PURPOSE_EMBED.
	 * @return array{video_id:int,user_id:int,expires:int,issued:int}|null Null when unusable.
	 */
	public static function verify( string $token, string $purpose = self::PURPOSE_STREAM ): ?array {
		$embed = self::PURPOSE_EMBED === $purpose;
		$parts = explode( '.', $token );
		if ( count( $parts ) !== ( $embed ? 5 : 4 ) ) {
			return null;
		}

		$signature = (string) array_pop( $parts );

		// A token has one spelling. Casting "5x" or "+5" to 5 would let one
		// token wear endless copies that all verify.
		$claim = array_map( 'absint', $parts );
		if ( implode( '.', $claim ) !== implode( '.', $parts ) ) {
			return null;
		}

		if ( $embed ) {
			list( $video_id, $user_id, $issued, $expires ) = $claim;
		} else {
			list( $video_id, $user_id, $expires ) = $claim;
			// A stream token is always minted for STREAM_TTL (StreamController::signed_url()).
			$issued = $expires - self::STREAM_TTL;
		}

		if ( ! $video_id || ! $expires ) {
			return null;
		}

		// Expiry first: a stale token is the common case and needs no crypto.
		if ( $expires < time() ) {
			return null;
		}

		// hash_equals, never ===, so a wrong signature costs the same time as a
		// right one and cannot be guessed a character at a time.
		$expected = $embed ? self::embed_signature( $video_id, $user_id, $issued, $expires ) : self::signature( $video_id, $user_id, $expires );
		if ( ! hash_equals( $expected, $signature ) ) {
			return null;
		}

		return array(
			'video_id' => $video_id,
			'user_id'  => $user_id,
			'expires'  => $expires,
			'issued'   => $issued,
		);
	}

	/**
	 * Who a token speaks for: the one identity check for every path that
	 * accepts one (embed page, its player calls, the stream).
	 *
	 * @param string $token    Raw token.
	 * @param string $purpose  self::PURPOSE_EMBED or self::PURPOSE_STREAM.
	 * @param int    $video_id The video the request is about; 0 = whichever the token names.
	 * @return array{video_id:int,user_id:int,expires:int,issued:int}|\WP_Error
	 *         The claim, or mediashield_embed_token_invalid (401) / mediashield_session_ended (403).
	 */
	public static function viewer( string $token, string $purpose, int $video_id = 0 ) {
		$claim = self::verify( $token, $purpose );
		if ( null === $claim || ( $video_id && $claim['video_id'] !== $video_id ) ) {
			return new \WP_Error( 'mediashield_embed_token_invalid', __( 'This video link has expired. Open the lesson again to get a fresh one.', 'mediashield' ), array( 'status' => 401 ) );
		}

		// A token minted before Viewers > Stop playback opens nothing more (Basecamp 10572492013).
		if ( \MediaShield\Access\SessionManager::playback_stopped_since( $claim['user_id'], $claim['issued'] ) ) {
			return new \WP_Error( 'mediashield_session_ended', __( 'This video was stopped by the site.', 'mediashield' ), array( 'status' => 403 ) );
		}

		return $claim;
	}

	/**
	 * The token: the claim and its signature.
	 */
	private static function sign( int $video_id, int $user_id, int $expires ): string {
		return implode(
			'.',
			array(
				$video_id,
				$user_id,
				$expires,
				self::signature( $video_id, $user_id, $expires ),
			)
		);
	}

	/**
	 * An embed token: the claim, its mint time and a purpose-bound signature.
	 */
	private static function sign_embed( int $video_id, int $user_id, int $issued, int $expires ): string {
		return implode( '.', array( $video_id, $user_id, $issued, $expires, self::embed_signature( $video_id, $user_id, $issued, $expires ) ) );
	}

	/**
	 * Embed signature: the purpose is part of the signed message, so a stream
	 * token's signature can never pass as an embed token's.
	 */
	private static function embed_signature( int $video_id, int $user_id, int $issued, int $expires ): string {
		return hash_hmac(
			'sha256',
			implode( '|', array( self::PURPOSE_EMBED, $video_id, $user_id, $issued, $expires ) ),
			wp_salt( 'auth' )
		);
	}

	/**
	 * Signature over the whole claim.
	 *
	 * Keyed on `wp_salt( 'auth' )`, so links do not survive a salt rotation —
	 * which is what an operator rotating salts is asking for.
	 */
	private static function signature( int $video_id, int $user_id, int $expires ): string {
		return hash_hmac(
			'sha256',
			implode( '|', array( $video_id, $user_id, $expires ) ),
			wp_salt( 'auth' )
		);
	}
}
