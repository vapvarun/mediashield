<?php
/**
 * The lesson a viewing belongs to is signed into its session token (1.4.5,
 * Basecamp 10570457566): a viewer cannot move their watching onto another
 * lesson by editing the token.
 *
 * Run: wp eval-file wp-content/plugins/mediashield/tests/access/test-token-context.php
 *
 * @package MediaShield
 */

use MediaShield\Access\SessionManager;

$fails = 0;
$check = function ( $label, $ok, $got = '' ) use ( &$fails ) {
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== (string) $got ? "  [got: $got]" : '' ) . "\n";
};
$make  = new ReflectionMethod( SessionManager::class, 'generate_token' );
$now   = gmdate( 'Y-m-d H:i:s' );
$token = (string) $make->invoke( null, 11, 22, 33, $now, 'learnomy_lesson:7' );
$plain = (string) $make->invoke( null, 11, 22, 33, $now );

$check( 'a signed lesson token validates and carries the lesson', 'learnomy_lesson:7' === ( SessionManager::validate_token( $token )['context'] ?? '' ) );
$check( 'another lesson in the same token is refused', false === SessionManager::validate_token( str_replace( 'learnomy_lesson:7', 'learnomy_lesson:8', $token ) ) );
$check( 'another kind of context is refused', false === SessionManager::validate_token( str_replace( 'learnomy_lesson:7', 'learndash_lesson:7', $token ) ) );
$parts = explode( '|', $plain );
array_splice( $parts, 4, 0, 'learnomy_lesson:7' );
$check( 'a lesson added to a token without one is refused', false === SessionManager::validate_token( implode( '|', $parts ) ) );
$parts = explode( '|', $token );
array_splice( $parts, 4, 1 );
$check( 'the lesson removed from a lesson token is refused', false === SessionManager::validate_token( implode( '|', $parts ) ) );
$check( 'a token without a lesson still validates (standalone and older players)', '' === ( SessionManager::validate_token( $plain )['context'] ?? 'x' ) );
echo $fails ? "RESULT: $fails FAILED\n" : "RESULT: ALL PASS\n";
