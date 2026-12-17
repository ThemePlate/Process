<?php

/**
 * @package ThemePlate
 */

namespace Tests;

use ThemePlate\Process\Report;
use ThemePlate\Process\Tasks;
use WP_UnitTestCase;

class TasksTest extends WP_UnitTestCase {
	private Tasks $tasks;
	private string $identifier;

	protected function setUp(): void {
		parent::setUp();

		$this->tasks = new Tasks( 'test' );

		$this->identifier = 'tpt_test';

		if ( 'test_runner_with_schedule_via_limit' === $this->getName() ) {
			$this->tasks->limit( 3 );
		}

		if ( 'test_runner_with_schedule_via_every' === $this->getName() ) {
			$this->tasks->every( 30 );
		}
	}

	public function test_instantiating_class_add_hooks(): void {
		$this->assertSame( 10, has_action( $this->identifier . '_event', array( $this->tasks, 'runner' ) ) );
		$this->assertSame( 10, has_filter( 'cron_schedules', array( $this->tasks, 'maybe_schedule' ) ) );
	}

	public function test_identifier_is_the_async_action_for_the_tpt_name(): void {
		$this->assertSame( 'tpa_d1ad5eded91e541339f8976072f6d5d01b21c1580e1370d9a3674fba677f1fbc', $this->tasks->get_identifier() );
	}

	public function test_empty_identifier_is_still_accepted(): void {
		$tasks = new Tasks( '' );

		$this->assertSame( 'tpa_ed68fa80e966a393e5ae10efb5b51f652788d579aebca4ff7e5912d1393d77a3', $tasks->get_identifier() );
		$this->assertSame( 10, has_action( 'tpt__event', array( $tasks, 'runner' ) ) );
	}

	public function test_ajax_request_without_action_add_hooks(): void {
		add_filter( 'wp_doing_ajax', '__return_true' );
		unset( $_REQUEST['action'] );

		$tasks = new Tasks( 'ajax' );

		remove_filter( 'wp_doing_ajax', '__return_true' );

		$this->assertSame( 10, has_action( 'init', array( $tasks, 'maybe_run' ) ) );
		$this->assertSame( 10, has_action( 'shutdown', array( $tasks, 'execute' ) ) );
	}

	public function test_ajax_request_for_own_action_skips_hooks(): void {
		add_filter( 'wp_doing_ajax', '__return_true' );

		$_REQUEST['action'] = 'tpa_own';

		$tasks = new class( 'own' ) extends Tasks {
			public function get_identifier(): string {
				return 'tpa_own';
			}
		};

		remove_filter( 'wp_doing_ajax', '__return_true' );
		unset( $_REQUEST['action'] );

		$this->assertFalse( has_action( 'init', array( $tasks, 'maybe_run' ) ) );
		$this->assertFalse( has_action( 'shutdown', array( $tasks, 'execute' ) ) );
	}

	public function test_execute_with_nothing_added(): void {
		$this->execute_runner();
		$this->assertSame( 0, did_filter( 'https_local_ssl_verify' ) );
	}

	public function test_execute_with_something_added(): void {
		$this->tasks->add( 'time' );
		$this->execute_runner();
		$this->assertSame( 1, did_filter( 'https_local_ssl_verify' ) );
	}

	public function test_removing_previously_added(): void {
		$callback = function (): void {};

		$this->tasks->add( $callback )->remove( $callback );
		$this->test_execute_with_nothing_added();
	}

	public function test_clearing_the_current_list(): void {
		$this->tasks->add( 'rand' )->add( 'pi' )->clear();
		$this->test_execute_with_nothing_added();
	}

	public function test_maybe_run(): void {
		do_action( 'init' );
		$this->expectNotToPerformAssertions();
	}

	public function test_each_report_callback_receives_the_run_report(): void {
		$reports  = array();
		$callback = function ( Report $report ) use ( &$reports ): void {
			$reports[] = $report;
		};

		$before = time();

		$this->tasks->add( 'strtoupper', array( 'done' ) )->report( $callback )->report( $callback );
		$this->execute_runner();

		$this->assertCount( 2, $reports );

		foreach ( $reports as $report ) {
			$this->assertSame(
				array(
					array(
						'task'   => array(
							'callback_func' => 'strtoupper',
							'callback_args' => array( 'done' ),
						),
						'output' => 'DONE',
					),
				),
				$report->data
			);
			$this->assertGreaterThanOrEqual( $before, $report->start );
			$this->assertGreaterThanOrEqual( $report->start, $report->end );
			$this->assertLessThanOrEqual( time(), $report->end );
		}
	}

	/** @param mixed $output */
	public function tasks_callback( $output ): void {
		$this->assertInstanceOf( Report::class, $output );
	}

	protected function execute_runner(): void {
		$this->tasks->execute();
		$this->tasks->runner( $this->identifier );
		do_action( $this->identifier . '_event', $this->identifier ); // Cleanup queue
	}

	public function test_limit_every_report_dump(): void {
		$limit  = 2;
		$every  = 4;
		$tasks  = array(
			array(
				'callback_func' => 'microtime',
				'callback_args' => array(),
			),
			array(
				'callback_func' => 'date',
				'callback_args' => array( 'l' ),
			),
			array(
				'callback_func' => 'mktime',
				'callback_args' => array( 'intended to fail' ),
			),
		);
		$report = array( $this, 'tasks_callback' );

		$data = $this->tasks
			->add( $tasks[0]['callback_func'], $tasks[0]['callback_args'] )
			->add( $tasks[1]['callback_func'], $tasks[1]['callback_args'] )
			->add( $tasks[2]['callback_func'], $tasks[2]['callback_args'] )
			->limit( $limit )->every( $every )->report( $report )->dump();

		$this->assertArrayHasKey( 'limit', $data );
		$this->assertArrayHasKey( 'every', $data );
		$this->assertArrayHasKey( 'tasks', $data );
		$this->assertArrayHasKey( 'report', $data );
		$this->assertSame( $limit, $data['limit'] );
		$this->assertSame( $every, $data['every'] );
		$this->assertSame( $tasks, $data['tasks'] );
		$this->assertSame( array( $report ), $data['report'] );
		$this->execute_runner();
	}

	public function test_runner_no_schedule(): void {
		$this->tasks->add( 'uniqid' );
		$this->execute_runner();
		$this->expectNotToPerformAssertions();
	}

	public function test_runner_with_schedule_via_limit(): void {
		for ( $i = 1; $i <= 4; $i++ ) {
			$this->tasks->add( 'localtime' );
		}

		$this->execute_runner();
		$this->expectNotToPerformAssertions();
	}

	public function test_runner_with_schedule_via_every(): void {
		for ( $i = 1; $i <= 2; $i++ ) {
			$this->tasks->add( 'timezone_version_get' );
		}

		$this->execute_runner();
		$this->expectNotToPerformAssertions();
	}

	public function test_runner_already_running_is_skipped(): void {
		$tasks = $this->createPartialMock( Tasks::class, array( 'get_queued', 'is_running' ) );

		$tasks->expects( self::never() )->method( 'get_queued' );
		$tasks->expects( self::once() )->method( 'is_running' )->willReturn( time() );

		/** @var Tasks $tasks */
		// @phpstan-ignore varTag.nativeType
		$tasks->runner( $this->identifier );
	}

	public function test_runner_nothing_queued_is_skipped(): void {
		$tasks = $this->createPartialMock( Tasks::class, array( 'get_queued', 'has_queued' ) );

		$tasks->expects( self::never() )->method( 'get_queued' );
		$tasks->expects( self::once() )->method( 'has_queued' )->willReturn( false );

		/** @var Tasks $tasks */
		// @phpstan-ignore varTag.nativeType
		$tasks->runner( $this->identifier );
	}

	/** @var string[] */
	public static array $called = array();

	public static function record_call( string $name ): void {
		self::$called[] = $name;
	}

	public static function record_lock(): void {
		self::$called[] = (string) get_transient( 'tpt_test_lock' );
	}

	public function test_stored_names_keep_the_tpt_prefix(): void {
		self::$called = array();

		add_filter( 'pre_http_request', '__return_true' );

		$this->tasks
			->add( array( self::class, 'record_lock' ) )
			->add( 'time' )
			->limit( 1 )
			->every( 30 )
			->execute();

		remove_filter( 'pre_http_request', '__return_true' );

		$this->assertStringStartsWith( 'tpt_test_tasks_', $this->tasks->get_queued()['key'] );
		$this->assertArrayHasKey( 'tpt_test_interval', $this->tasks->maybe_schedule( array() ) );

		$this->tasks->runner( 'tpt_test' );

		$this->assertCount( 1, self::$called );
		$this->assertMatchesRegularExpression( '/^[1-9][0-9]*$/', self::$called[0] );
		$this->assertFalse( get_transient( 'tpt_test_lock' ) );
		$this->assertIsInt( wp_next_scheduled( 'tpt_test_event', array( 'tpt_test' ) ) );

		do_action( 'tpt_test_event', 'tpt_test' );

		$this->assertFalse( $this->tasks->has_queued() );
		$this->assertFalse( wp_next_scheduled( 'tpt_test_event', array( 'tpt_test' ) ) );
	}

	public function test_saved_batch_resumes_on_init(): void {
		self::$called = array();

		update_option(
			'tpt_resume_tasks_1',
			array(
				array(
					'callback_func' => array( self::class, 'record_call' ),
					'callback_args' => array( 'saved' ),
				),
			),
			false
		);

		$tasks = new Tasks( 'resume' );

		do_action( 'init' );

		$this->assertSame( array( 'saved' ), self::$called );
		$this->assertFalse( $tasks->has_queued() );
		$this->assertFalse( get_option( 'tpt_resume_tasks_1' ) );
	}

	public function test_empty_queued_tasks_is_deleted(): void {
		$tasks = $this->createPartialMock( Tasks::class, array( 'next_scheduled', 'has_queued', 'get_queued' ) );

		$tasks->expects( self::never() )->method( 'next_scheduled' );
		$tasks->expects( self::once() )->method( 'has_queued' )->willReturn( true );
		$tasks->expects( self::once() )->method( 'get_queued' )->willReturn(
			array(
				'key'   => $this->identifier,
				'tasks' => array(),
			)
		);

		/** @var Tasks $tasks */
		// @phpstan-ignore varTag.nativeType
		$tasks->runner( $this->identifier );
	}
}
