<?php
/**
 * Loaded before the tool in one test, so that `https://` answers from here and nothing leaves this machine.
 *
 * It has two new pull requests and one old one. GITHUB_STAND_IN makes it fail: `down` or `message`.
 *
 * @package WooCommerce\WooPaymentsPort
 */

declare( strict_types=1 );

stream_wrapper_unregister( 'https' );
stream_wrapper_register(
	'https',
	get_class(
		new class() {
			/**
			 * Set by PHP.
			 *
			 * @var resource|null
			 */
			public $context;

			/**
			 * What is left to read.
			 *
			 * @var string
			 */
			private string $body = '';

			/**
			 * Opens an address.
			 *
			 * @param string $address The address.
			 */
			public function stream_open( string $address ): bool {
				$first      = str_starts_with( $address, 'https://api.github.com/repos/Automattic/woocommerce-payments/pulls?state=all&sort=created&direction=desc&per_page=100&page=' );
				$sent       = is_resource( $this->context ) ? (string) json_encode( stream_context_get_options( $this->context ) ) : '';
				$this->body = 'message' === getenv( 'GITHUB_STAND_IN' ) ? '{"message":"Slow down"}' : '[{"number":1000002},{"number":1000001},{"number":2}]';
				return 'down' !== getenv( 'GITHUB_STAND_IN' ) && $first && str_contains( $sent, 'User-Agent: ' );
			}

			/**
			 * Reads a part.
			 *
			 * @param int $count Number of bytes.
			 */
			public function stream_read( int $count ): string {
				$part       = substr( $this->body, 0, $count );
				$this->body = substr( $this->body, $count );
				return $part;
			}

			/**
			 * Whether all is read.
			 */
			public function stream_eof(): bool {
				return '' === $this->body;
			}

			/**
			 * Nothing to say.
			 *
			 * @return array<int>
			 */
			public function stream_stat(): array {
				return array();
			}
		}
	)
);
