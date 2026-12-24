<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Port;

use Automattic\WooCommerce\WooPaymentsPort\Git\Workshop;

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
	 * @param string|null $path Path in core, or null when the tool writes no entry.
	 * @param string      $text The entry.
	 * @param string|null $note What a person must know about it.
	 */
	private function __construct( public readonly ?string $path, public readonly string $text, public readonly ?string $note ) {
	}

	/**
	 * Makes the entry for a port.
	 *
	 * @param SourceCommit $source   The extension commit.
	 * @param string       $title    Its title, without references that GitHub would see.
	 * @param Workshop     $workshop The workshop.
	 * @param bool         $released Whether a WooCommerce release has the built-in.
	 */
	public static function make( SourceCommit $source, string $title, Workshop $workshop, bool $released ): self {
		$path = self::FOLDER . 'woopayments-' . $source->short_name();
		if ( ! $released ) {
			return new self( $path, "Significance: patch\nType: dev\nComment: WooPayments (new in this release): $title\n", null );
		}
		$entries = array_filter( $source->changes, static fn( array $change ): bool => 'D' !== $change['status'] && 1 === preg_match( '~^changelog/[^.]~', $change['path'] ) );
		if ( 1 !== count( $entries ) ) {
			return new self( null, '', 'The extension change has ' . ( $entries ? count( $entries ) : 'no' ) . ' changelog entries, so none was copied. Write one: pnpm --filter=@woocommerce/plugin-woocommerce changelog add' );
		}
		$entry             = trim( (string) $workshop->git->show( $source->commit, array_values( $entries )[0]['path'] ) ) . "\n";
		[ $header, $body ] = explode( "\n\n", $entry, 2 ) + array( 1 => '' );
		if ( '' !== trim( $body ) && 1 === preg_match( '/^Type:\s*dev\s*$/mi', $header ) ) {
			// In core any sentence below the header is published, and a dev change is not for merchants.
			$entry = $header . "\nComment: " . preg_replace( '/\s+/', ' ', trim( $body ) ) . "\n";
		}
		return new self( $path, $entry, 'The changelog entry is the extension\'s. Check that merchants should see it, and its wording.' );
	}
}
