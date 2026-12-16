<?php
/**
 * Stand-in for WB Ad Manager Pro 3.2.1's Video_Ad_Resolver (slot kinds).
 *
 * @package MediaShield\Tests
 */

namespace WBAM_Pro\Modules\AdTypes;

/**
 * Records the kinds asked for; fills a slot only with an ad of that kind or 'any'.
 */
class Video_Ad_Resolver {

	const SLOT_KINDS = true;

	/** @var array Creatives returned by available(). */
	public static $ads = array();

	/** @var mixed Last $count_or_kinds received. */
	public static $asked = null;

	public static function available() {
		return self::$ads;
	}

	public static function fill_slots( array $creatives, $count_or_kinds, $placement = '' ) {
		self::$asked = $count_or_kinds;
		$out         = array();
		foreach ( (array) $count_or_kinds as $i => $kind ) {
			foreach ( $creatives as $ad ) {
				if ( in_array( $ad['slot'] ?? 'any', array( $kind, 'any' ), true ) ) {
					$out[ $i ] = $ad;
					break;
				}
			}
		}
		return $out;
	}
}
