<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use Closure;
use Error;
use ReflectionClass;
use ReflectionMethod;
use ThemePlate\Process\Report;
use PHPUnit\Framework\TestCase;

class ReportTest extends TestCase {
	/**
	 * @return array<string, array<int, mixed>>
	 */
	public function for_to_string(): array {
		return array(
			'with empty data'       => array( array() ),
			'with numeric data'     => array( array( 'test', 'this' ) ),
			'with associative data' => array(
				array(
					'one'     => 'more',
					'another' => 'try',
				),
			),
			'with multidimension  ' => array(
				array(
					'here' => array( 1, 2 ),
					'say'  => array(
						'yes' => 'Please',
						'no'  => 'Sorry',
					),
				),
			),
		);
	}

	/**
	 * @dataProvider for_to_string
	 *
	 * @param array<int, mixed> $data
	 */
	public function test_to_string( array $data ): void {
		$time   = time();
		$report = new Report( $data, $time, $time );
		$time   = gmdate( Report::DATE_FORMAT, $time );

		$this->assertStringStartsWith( 'Tasks: Array', $report );
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_print_r
		$this->assertStringContainsString( print_r( $data, true ), $report );
		$this->assertStringContainsString( 'Start: ' . $time, $report );
		$this->assertStringContainsString( 'End: ' . $time, $report );
	}

	/**
	 * @return array<string, array{string, Closure(Report): void}>
	 */
	public function for_changes_after_construction(): array {
		return array(
			'assign data'         => array(
				'data',
				function ( Report $report ): void {
					$report->data = array(); // @phpstan-ignore property.readOnlyAssignOutOfClass
				},
			),
			'assign start'        => array(
				'start',
				function ( Report $report ): void {
					$report->start = 0; // @phpstan-ignore property.readOnlyAssignOutOfClass
				},
			),
			'increment end'       => array(
				'end',
				function ( Report $report ): void {
					++$report->end; // @phpstan-ignore property.readOnlyAssignOutOfClass
				},
			),
			'write a data key'    => array(
				'data',
				function ( Report $report ): void {
					$report->data[0]['output'] = 'changed'; // @phpstan-ignore property.readOnlyAssignOutOfClass
				},
			),
			'append to data'      => array(
				'data',
				function ( Report $report ): void {
					$report->data[] = $report->data[0]; // @phpstan-ignore property.readOnlyAssignOutOfClass
				},
			),
			'unset a data key'    => array(
				'data',
				function ( Report $report ): void {
					unset( $report->data[0] ); // @phpstan-ignore property.readOnlyAssignOutOfClass
				},
			),
			'reference data'      => array(
				'data',
				function ( Report $report ): void {
					$data = &$report->data; // @phpstan-ignore property.readOnlyAssignByRef
				},
			),
			'foreach data by ref' => array(
				'data',
				function ( Report $report ): void {
					foreach ( $report->data as &$entry ) {
						$entry = array();
					}
				},
			),
			'unset start'         => array(
				'start',
				function ( Report $report ): void {
					unset( $report->start ); // @phpstan-ignore unset.readOnlyProperty
				},
			),
		);
	}

	/**
	 * @dataProvider for_changes_after_construction
	 *
	 * @param Closure(Report): void $change
	 */
	public function test_cannot_be_changed_after_construction( string $property, Closure $change ): void {
		$data   = array(
			array(
				'task'   => array(
					'callback_func' => 'time',
					'callback_args' => array(),
				),
				'output' => 1700000000,
			),
		);
		$report = new Report( $data, 1700000000, 1700000005 );

		try {
			$change( $report );
			$this->fail( 'No error was thrown.' );
		} catch ( Error $e ) {
			// The wording differs across PHP versions ("Cannot modify", "Cannot indirectly modify", "Cannot unset").
			$this->assertMatchesRegularExpression( '/readonly property ThemePlate\\\\Process\\\\Report::\$' . $property . '$/', $e->getMessage() );
		}

		$this->assertSame( $data, $report->data );
		$this->assertSame( 1700000000, $report->start );
		$this->assertSame( 1700000005, $report->end );
	}

	public function test_constructor_keeps_its_parameters(): void {
		$parameters = array();

		foreach ( ( new ReflectionMethod( Report::class, '__construct' ) )->getParameters() as $parameter ) {
			$parameters[ $parameter->getName() ] = (string) $parameter->getType();
		}

		$this->assertSame(
			array(
				'data'  => 'array',
				'start' => 'int',
				'end'   => 'int',
			),
			$parameters
		);

		$report = new Report( end: 1700000005, data: array(), start: 1700000000 );

		$this->assertSame( array(), $report->data );
		$this->assertSame( 1700000000, $report->start );
		$this->assertSame( 1700000005, $report->end );
	}

	public function test_properties_are_promoted_public_readonly(): void {
		$properties = array();

		foreach ( ( new ReflectionClass( Report::class ) )->getProperties() as $property ) {
			$properties[ $property->getName() ] = array(
				'public'   => $property->isPublic(),
				'readonly' => $property->isReadOnly(),
				'promoted' => $property->isPromoted(),
			);
		}

		$expected = array(
			'public'   => true,
			'readonly' => true,
			'promoted' => true,
		);

		$this->assertSame(
			array(
				'data'  => $expected,
				'start' => $expected,
				'end'   => $expected,
			),
			$properties
		);
	}

	public function test_class_is_neither_final_nor_readonly(): void {
		$class = new ReflectionClass( Report::class );

		$this->assertFalse( $class->isFinal() );
		$this->assertFalse( $class->isReadOnly() );
	}
}
