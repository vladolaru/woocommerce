<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Messages;

/**
 * Finds what GitHub would still treat as a reference in a rewritten message.
 *
 * It shares no pattern with ReferenceRewriter on purpose: a mistake there must not hide itself here.
 */
final class ReferenceChecker {

	/** Texts to look for, by name. */
	private const FINDINGS = array(
		'#N'                         => '/#\d+(?![\w-])/',
		'GH-N'                       => '/(?<![\w-])GH-\d+(?![\w-])/i',
		'@name'                      => '/(?<!\w)@[A-Za-z0-9]/',
		'github.com address'         => '~(?<![\w.@-])(?:https?://)?(?:www\.)?github\.com/[\w.-]+/[\w.-]+/(?:pull|issues)/\d+~i',
		'closing word before /pull/' => '~\b(?:close[sd]?|fix(?:e[sd])?|resolve[sd]?)\b:?\s+<?https?://redirect\.github\.com/[\w.-]+/[\w.-]+/pull/\d+~i',
	);

	/**
	 * Checks a message.
	 *
	 * @param string $message Commit message.
	 * @return list<string> One line for each finding: line number, kind and the line itself.
	 */
	public static function findings( string $message ): array {
		$findings = array();
		foreach ( explode( "\n", $message ) as $number => $line ) {
			$without = (string) preg_replace( array( '~(?:https?://|www\.)[^\s<>"\'`()\[\]]+~i', '/&#(?:\d+|x[0-9a-f]+);/i' ), ' ', $line );
			foreach ( self::FINDINGS as $kind => $pattern ) {
				// The first three are looked for outside addresses, the others are addresses.
				$count = preg_match_all( $pattern, str_contains( $kind, '/' ) || str_contains( $kind, '.' ) ? $line : $without );
				array_push( $findings, ...array_fill( 0, (int) $count, ( $number + 1 ) . ": $kind: " . rtrim( $line, "\r" ) ) );
			}
		}
		return $findings;
	}
}
