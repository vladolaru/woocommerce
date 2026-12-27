<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\RulesPage;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * This folder is public. A reason in it says something about the code, and not who decided it, when, or what is planned.
 */
final class PublicTextTest extends TestCase {

	/** What must not be in any file, by name. */
	private const NOT_HERE = array(
		'the id of an issue in a tracker' => '/\bWOO[A-Z]*\d*-\d+\b/',
		'a date'                          => '/\b20\d\d-[01]\d-[0-3]\d\b/',
		'who or when, of a decision'      => "/\\b(?:owner(?:'s)? (?:decided|decision|has not|answer)|the project's owner|decided on|not decided yet|not agreed|approved by|approved on)\\b/i",
		'work that is not merged'         => '~\blocal/[a-z]|\bnot merged yet\b|\bneither is merged\b~i',
	);

	/** Files with a date that is a fact about data, and this one. The dates in RulesPage::LINKS say when something was tried. */
	private const LEFT_OUT = array( 'composer.lock', 'tests/Support/RulesPage.php', 'tests/Unit/PublicTextTest.php', 'tests/Unit/MessagesTest.php' );

	/**
	 * No file of the package has such a text.
	 */
	public function test_the_package_can_be_public(): void {
		$found = array();
		foreach ( new \DirectoryIterator( TinyExtension::PACKAGE ) as $entry ) {
			$name = $entry->getFilename();
			if ( $entry->isDot() || in_array( $name, array( 'vendor', 'node_modules', '.git' ), true ) ) {
				continue;
			}
			$files = $entry->isDir() ? Folders::read( $entry->getPathname() ) : array( '' => (string) file_get_contents( $entry->getPathname() ) );
			foreach ( $files as $path => $text ) {
				$file = rtrim( "$name/$path", '/' );
				$text = str_replace( RulesPage::LINKS, '', $text );
				foreach ( in_array( $file, self::LEFT_OUT, true ) ? array() : self::NOT_HERE as $what => $pattern ) {
					if ( 1 === preg_match( $pattern, $text, $match, PREG_OFFSET_CAPTURE ) ) {
						$found[] = "$file:" . ( substr_count( $text, "\n", 0, $match[0][1] ) + 1 ) . " has $what: {$match[0][0]}";
					}
				}
			}
		}
		$this->assertSame( array(), $found, 'Write the reason about the code. The rest belongs into the pull request.' );
	}

	/**
	 * Three pages say the same about links in old messages, so a reader of any of them knows it.
	 */
	public function test_what_is_said_about_links(): void {
		foreach ( array( 'README.md', 'REVIEW.md', 'docs/RULES.md' ) as $page ) {
			$this->assertStringContainsString( RulesPage::LINKS, (string) file_get_contents( TinyExtension::PACKAGE . "/$page" ), $page );
		}
	}
}
