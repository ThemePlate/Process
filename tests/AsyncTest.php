<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use InvalidArgumentException;
use ThemePlate\Process\Async;
use WP_Ajax_UnitTestCase;
use WPAjaxDieStopException;

class AsyncTest extends WP_Ajax_UnitTestCase {
	public function test_instantiating_class_add_hooks(): void {
		$async = new Async( 'my_job', 'time' );

		$this->assertSame( 10, has_action( 'wp_ajax_' . $async->get_identifier(), array( $async, 'handle' ) ) );
		$this->assertSame( 10, has_action( 'wp_ajax_nopriv_' . $async->get_identifier(), array( $async, 'handle' ) ) );
	}

	/** @return array<string, array<int, string>> */
	public function for_identifier_hashing(): array {
		return array(
			'a plain identifier'        => array( 'my_job', 'tpa_1755cc87e3b072b2e75e86741d9f940fbf41e9c793597166326c142748207f1d' ),
			'surrounding whitespace'    => array( ' my_job ', 'tpa_bd2d4b93bb8fa5251f4520fbbc57c5b8de46c02c42298c9f583b8027ea4f674a' ),
			'a namespaced class name'   => array( 'ThemePlate\Cache', 'tpa_1b11fc5d3154f0f458b56e92c58406c1aca8ce128702a49c653a513d547bdcf4' ),
			'the name Tasks would pass' => array( 'tpt_test', 'tpa_d1ad5eded91e541339f8976072f6d5d01b21c1580e1370d9a3674fba677f1fbc' ),
		);
	}

	/** @dataProvider for_identifier_hashing */
	public function test_action_is_the_sha256_of_the_identifier_as_given( string $identifier, string $action ): void {
		$async = new Async( $identifier, 'time' );

		$this->assertSame( $action, $async->get_identifier() );
		$this->assertSame( 10, has_action( 'wp_ajax_' . $action, array( $async, 'handle' ) ) );
		$this->assertSame( 10, has_action( 'wp_ajax_nopriv_' . $action, array( $async, 'handle' ) ) );
	}

	/** @return array<string, array<int, string>> */
	public function for_empty_identifier(): array {
		return array(
			'an empty string'  => array( '' ),
			'a space'          => array( ' ' ),
			'mixed whitespace' => array( " \t\n\r\0\x0B" ),
		);
	}

	/** @dataProvider for_empty_identifier */
	public function test_empty_identifier_throws_before_any_hook( string $identifier ): void {
		$before = $this->ajax_hook_names();

		try {
			new Async( $identifier, 'time' );
			$this->fail( 'Expected InvalidArgumentException' );
		} catch ( InvalidArgumentException $exception ) {
			$this->assertSame( $before, $this->ajax_hook_names() );
		}
	}

	/** @return list<int|string> */
	protected function ajax_hook_names(): array {
		global $wp_filter;

		return array_values(
			array_filter(
				array_keys( $wp_filter ),
				function ( $name ): bool {
					return 0 === strpos( (string) $name, 'wp_ajax_' );
				}
			)
		);
	}

	public function test_same_identifier_gives_same_action_in_any_order(): void {
		$report = function (): void {};
		$email  = function (): void {};

		$sending_report   = new Async( 'report', $report );
		$sending_email    = new Async( 'email', $email );
		$receiving_email  = new Async( 'email', $email );
		$receiving_report = new Async( 'report', $report );

		$this->assertSame( $sending_report->get_identifier(), $receiving_report->get_identifier() );
		$this->assertSame( $sending_email->get_identifier(), $receiving_email->get_identifier() );
		$this->assertNotSame( $sending_report->get_identifier(), $sending_email->get_identifier() );
	}

	public function test_first_registration_handles_a_shared_identifier(): void {
		$called = array();
		$first  = new Async(
			'shared',
			function () use ( &$called ): void {
				$called[] = 'first';
			}
		);

		new Async(
			'shared',
			function () use ( &$called ): void {
				$called[] = 'second';
			}
		);

		$_POST['nonce'] = wp_create_nonce( $first->get_identifier() );

		try {
			$this->_handleAjax( $first->get_identifier() );
		} catch ( WPAjaxDieStopException $exception ) {
			$this->assertSame( '', $exception->getMessage() );
		}

		$this->assertSame( array( 'first' ), $called );
	}

	public function test_handle_and_dispatch(): void {
		$async = new Async(
			'my_job',
			function (): void {}
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		global $_POST;

		$_POST['nonce'] = wp_create_nonce( $async->get_identifier() );

		try {
			$this->_handleAjax( $async->get_identifier() );
		} catch ( WPAjaxDieStopException $exception ) {
			$this->assertSame( '', $exception->getMessage() );
		}

		$this->assertFalse( $async->dispatch() );
	}

	public function test_dispatch_posts_action_nonce_and_data(): void {
		$body  = array();
		$async = new Async( 'my_job', 'date', array( 'Y' ) );

		add_filter(
			'pre_http_request',
			function ( $response, array $args ) use ( &$body ): array {
				$body = $args['body'];

				return array();
			},
			10,
			2
		);

		$this->assertFalse( $async->dispatch() );
		$this->assertSame( array( 'action', 'nonce', 'data' ), array_keys( $body ) );
		$this->assertSame( 'tpa_1755cc87e3b072b2e75e86741d9f940fbf41e9c793597166326c142748207f1d', $body['action'] );
		$this->assertSame( 1, wp_verify_nonce( $body['nonce'], 'tpa_1755cc87e3b072b2e75e86741d9f940fbf41e9c793597166326c142748207f1d' ) );
		$this->assertSame(
			array(
				'callback_func' => 'date',
				'callback_args' => array( 'Y' ),
			),
			$body['data']
		);
	}

	/** @return array<string, array<int, mixed>> */
	public function for_rejected_nonce(): array {
		return array(
			'a missing nonce'     => array( null ),
			'an array-valued one' => array( array( 'x' ) ),
		);
	}

	/**
	 * @dataProvider for_rejected_nonce
	 * @param mixed $nonce
	 */
	public function test_handle_with_unusable_nonce_is_rejected( $nonce ): void {
		$called = false;
		$async  = new Async(
			'my_job',
			function () use ( &$called ): void {
				$called = true;
			}
		);

		if ( null !== $nonce ) {
			$_POST['nonce'] = $nonce;
		}

		// Unmask the warnings the parent suppresses, only for the handler, so PHP 8 reports a bad nonce.
		add_action(
			'wp_ajax_' . $async->get_identifier(),
			function (): void {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting, WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting
				error_reporting( error_reporting() | E_WARNING );
			},
			9
		);

		try {
			$this->_handleAjax( $async->get_identifier() );
		} catch ( WPAjaxDieStopException $exception ) {
			$this->assertSame( '', $exception->getMessage() );
		}

		$this->assertFalse( $called );
	}

	/** @return array<string, array<int, mixed>> */
	public function for_then_and_catch(): array {
		return array(
			'with a successful execution' => array( array( 'here' ) ),
			'with a failed execution'     => array( array( array( 'here' ) ) ),
		);
	}

	/**
	 * @dataProvider for_then_and_catch
	 * @param array<int, mixed> $args
	 */
	public function test_then_and_catch( array $args ): void {
		$async = new Async( 'my_job', array( $this, 'ajax_callback' ), $args );

		$async->then( array( $this, 'then_callback' ) );
		$async->catch( array( $this, 'catch_callback' ) );

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		global $_POST;

		$_POST['nonce'] = wp_create_nonce( $async->get_identifier() );

		$this->expectException( 'WPAjaxDieStopException' );
		$this->_handleAjax( $async->get_identifier() );
	}

	public function ajax_callback( string $test ): string {
		return 'Hello from ' . $test;
	}

	public function then_callback( string $output ): void {
		$this->assertSame( $this->ajax_callback( 'here' ), $output );
	}

	public function catch_callback( string $output ): void {
		$this->assertNotSame( $this->ajax_callback( 'here' ), $output );
	}
}
