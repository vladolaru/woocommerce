<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages;

use Automattic\WooCommerce\WooPaymentsPort\Git\Git;

/**
 * The core changelog entry of a port.
 *
 * Until the built-in is released ("released_in_core" in config/extension.json) the entry only has a comment, which core
 * keeps out of the public changelog. After that, the extension's own entry is copied; whether it should be public, and
 * its wording, is for the developer and the reviewers.
 */
final class ChangelogEntry {

	/** Where core keeps its entries. */
	private const FOLDER = 'plugins/woocommerce/changelog/';

	/**
	 * Holds the entry.
	 *
	 * @param array<string, string> $files The entry keyed by its path in core, or nothing when the tool writes none.
	 * @param string                $note  What a person must know about it, or nothing.
	 */
	private function __construct( public readonly array $files, public readonly string $note = '' ) {
	}

	/**
	 * Makes the entry for a port.
	 *
	 * @param Change $change    The extension's change.
	 * @param Git    $extension The clone of the extension.
	 * @param bool   $released  Whether a WooCommerce release has the built-in.
	 */
	public static function make( Change $change, Git $extension, bool $released ): self {
		$path = self::FOLDER . 'woopayments-' . $change->short_name();
		if ( ! $released ) {
			return new self( array( $path => "Significance: patch\nType: dev\nComment: WooPayments (new in this release): $change->title\n" ) );
		}
		$entries = $change->paths( static fn( string $path ): bool => 'D' !== $change->paths[ $path ] && 1 === preg_match( '~^changelog/[^.]~', $path ) );
		if ( 1 !== count( $entries ) ) {
			return new self( array(), 'The extension change has ' . ( $entries ? count( $entries ) : 'no' ) . ' changelog entries, so none was copied. Write one: pnpm --filter=@woocommerce/plugin-woocommerce changelog add' );
		}
		$entry             = trim( (string) $extension->show( $change->commit, $entries[0] ) ) . "\n";
		[ $header, $body ] = explode( "\n\n", $entry, 2 ) + array( 1 => '' );
		if ( '' !== trim( $body ) && 1 === preg_match( '/^Type:\s*dev\s*$/mi', $header ) ) {
			// In core any sentence below the header is published, and a dev change is not for merchants.
			$entry = $header . "\nComment: " . preg_replace( '/\s+/', ' ', trim( $body ) ) . "\n";
		}
		return new self( array( $path => $entry ), 'The changelog entry is the extension\'s. Check that merchants should see it, and its wording.' );
	}
}
