<?php
/**
 * An ability that works out its schemas when they are first read.
 *
 * @package MediaShield\REST
 */

namespace MediaShield\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Most input schemas are a REST route's own arguments, and WordPress can build
 * its list of abilities before those routes are registered.
 *
 * @since 1.4.7
 */
class Ability extends \WP_Ability {

	/**
	 * Gives the input and the output schema.
	 *
	 * @var callable(): array{0: array, 1: array}
	 */
	protected $schemas;

	/**
	 * Input schema.
	 */
	public function get_input_schema(): array {
		return ( $this->schemas )()[0];
	}

	/**
	 * Output schema.
	 */
	public function get_output_schema(): array {
		return ( $this->schemas )()[1];
	}
}
