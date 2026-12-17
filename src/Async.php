<?php

/**
 * Helper for background process
 *
 * @package ThemePlate
 * @since 0.1.0
 */

namespace ThemePlate\Process;

use InvalidArgumentException;
use Throwable;

class Async {

	private readonly string $identifier;
	/**
	 * @var callable
	 */
	private $callback_func;
	/**
	 * @var array<int, mixed>
	 */
	private readonly array $callback_args;
	/**
	 * @var ?callable
	 */
	private $success_callback;
	/**
	 * @var ?callable
	 */
	private $error_callback;
	/**
	 * @var mixed
	 */
	private $success_output;
	private string $error_output = '';


	/**
	 * @param string            $identifier    Unique name of the job, the same in every request that registers it
	 * @param array<int, mixed> $callback_args
	 *
	 * @throws InvalidArgumentException When the identifier is empty after trimming.
	 */
	public function __construct( string $identifier, callable $callback_func, array $callback_args = array() ) {

		if ( '' === trim( $identifier ) ) {
			throw new InvalidArgumentException( 'Async identifier must not be empty.' );
		}

		$this->identifier    = 'tpa_' . hash( 'sha256', $identifier );
		$this->callback_func = $callback_func;
		$this->callback_args = $callback_args;

		add_action( 'wp_ajax_' . $this->identifier, array( $this, 'handle' ) );
		add_action( 'wp_ajax_nopriv_' . $this->identifier, array( $this, 'handle' ) );

	}


	public function get_identifier(): string {

		return $this->identifier;

	}


	public function handle(): void {

		session_write_close();

		$nonce = $_REQUEST['nonce'] ?? '';

		if ( is_string( $nonce ) && wp_verify_nonce( $nonce, $this->identifier ) ) {
			try {
				$this->success_output = call_user_func_array( $this->callback_func, $this->callback_args );
			} catch ( Throwable $e ) {
				$this->error_output = $e->getMessage();
			} finally {
				$this->trigger();
			}
		}

		wp_die();

	}


	public function dispatch( ?string $custom_url = null ): bool {

		// phpcs:ignore Universal.Operators.DisallowShortTernary
		$post_url  = $custom_url ?: admin_url( 'admin-ajax.php' );
		$post_args = array(
			'timeout'   => defined( 'PROCESS_ASYNC_TIMEOUT' ) ? PROCESS_ASYNC_TIMEOUT : 1,
			'blocking'  => false,
			'body'      => array(
				'action' => $this->identifier,
				'nonce'  => wp_create_nonce( $this->identifier ),
				'data'   => array(
					'callback_func' => $this->callback_func,
					'callback_args' => $this->callback_args,
				),
			),
			'cookies'   => $_COOKIE,
			'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
		);

		$response = wp_remote_post( esc_url_raw( $post_url ), $post_args );

		return is_wp_error( $response );

	}


	public function then( callable $callback ): Async {

		$this->success_callback = $callback;

		return $this;

	}


	public function catch( callable $callback ): Async {

		$this->error_callback = $callback;

		return $this;

	}


	private function trigger(): void {

		if ( $this->error_callback && $this->error_output ) {
			call_user_func( $this->error_callback, $this->error_output );
		}

		if ( $this->success_callback && $this->success_output ) {
			call_user_func( $this->success_callback, $this->success_output );
		}

	}

}
