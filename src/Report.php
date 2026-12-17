<?php

/**
 * @package ThemePlate
 * @since   0.1.0
 */

namespace ThemePlate\Process;

/**
 * @phpstan-import-type Data from Tasks
 */
class Report implements \Stringable {

	public const DATE_FORMAT = 'Y-m-d H:i:s';


	/** @param Data $data */
	public function __construct(
		public readonly array $data,
		public readonly int $start,
		public readonly int $end
	) {}


	public function __toString(): string {

		$lines = array();

		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
		$lines[] = 'Tasks: ' . print_r( $this->data, true );
		$lines[] = 'Start: ' . gmdate( self::DATE_FORMAT, $this->start );
		$lines[] = 'End: ' . gmdate( self::DATE_FORMAT, $this->end );

		return implode( "\n", $lines );

	}

}
