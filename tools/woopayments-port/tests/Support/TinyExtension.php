<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Support;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Git\Workshop;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameProposer;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ExtensionTree;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewriter;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewritten;

/**
 * The synthetic extension in tests/fixtures/extension, rewritten with the package's real configuration. Only the list of
 * code that core removes is made up here.
 */
final class TinyExtension {

	/** The package's folder. */
	public const PACKAGE = __DIR__ . '/../..';

	/** The namespace of the built-in. */
	public const ROOT = 'Automattic\\WooCommerce\\Internal\\WooPayments';

	/** The fixtures' folder. */
	public const FIXTURES = __DIR__ . '/../fixtures';

	/** The code that core removes in these tests. */
	private const REMOVED = array( 'includes/retired/', 'tests/unit/helpers/class-wc-helper-retired.php', 'client/retired-page/' );

	/**
	 * A repository to hold the trees, shared by all tests of a run.
	 *
	 * @var Workshop|null
	 */
	private static ?Workshop $workshop = null;

	/**
	 * Rewrites the synthetic extension.
	 *
	 * @param array<string, string> $changes Files to add or replace first, keyed by path.
	 * @param array<string, string> $names   More names.
	 * @param Config|null           $exceptions Other exceptions than the package's.
	 */
	public static function rewrite( array $changes = array(), array $names = array(), ?Config $exceptions = null ): Rewritten {
		return ( new Rewriter( Config::read( self::PACKAGE . '/config/rewriter.json' ), self::layout(), self::PACKAGE . '/templates', self::proposer() ) )->rewrite( self::tree( $changes, $exceptions ), self::names( $names ) );
	}

	/**
	 * The parsed synthetic extension.
	 *
	 * @param array<string, string> $changes    Files to add or replace first, keyed by path.
	 * @param Config|null           $exceptions Other exceptions than the package's.
	 */
	public static function tree( array $changes = array(), ?Config $exceptions = null ): ExtensionTree {
		self::$workshop ??= new Workshop( Folders::make() . '/workshop', Folders::make() );

		$files = array();
		foreach ( self::$workshop->write_blobs( $changes + Folders::read( self::FIXTURES . '/extension' ) ) as $path => $id ) {
			$files[ $path ] = array(
				'mode' => '100644',
				'id'   => $id,
			);
		}
		return new ExtensionTree( self::$workshop->git, self::$workshop->write_tree( $files ), self::layout(), 'woocommerce-payments.php', $exceptions ?? Config::read( self::PACKAGE . '/config/exceptions.json' ) );
	}

	/**
	 * The package's config/layout.json, with the list of removed code from above and no open places.
	 */
	public static function layout_file(): string {
		$rows = array_map(
			static fn( string $path ): array => array(
				'path'   => $path,
				'reason' => 'For the tests.',
			),
			self::REMOVED
		);
		return (string) json_encode(
			array(
				'removed_from_core' => $rows,
				'open'              => array(),
			) + Json::read( self::PACKAGE . '/config/layout.json' ),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		);
	}

	/**
	 * The folders, with the list of removed code from above.
	 */
	private static function layout(): Layout {
		$folder = Folders::make();
		Folders::write( $folder, array( 'layout.json' => self::layout_file() ) );
		return new Layout( Config::read( "$folder/layout.json" ) );
	}

	/**
	 * The names of the synthetic extension's classes.
	 *
	 * @param array<string, string> $more More names.
	 */
	public static function names( array $more = array() ): NameTable {
		return new NameTable( $more + NameTable::from_folder( self::FIXTURES, self::ROOT )->rows );
	}

	/**
	 * The naming rules with the package's configuration.
	 */
	public static function proposer(): NameProposer {
		return new NameProposer( Config::read( self::PACKAGE . '/config/names.json' ), self::layout(), array( 'WCPay', 'WooCommerce\\Payments' ) );
	}

	/**
	 * The files of a rewritten extension that have new content.
	 *
	 * @param Rewritten $rewritten The rewritten extension.
	 * @return array<string, string> Contents keyed by core path.
	 */
	public static function contents( Rewritten $rewritten ): array {
		return array_map( static fn( array $file ): string => $file['text'], $rewritten->written );
	}
}
