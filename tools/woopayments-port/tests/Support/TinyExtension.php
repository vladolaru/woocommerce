<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Support;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Automattic\WooCommerce\WooPaymentsPort\Git\Objects;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameProposer;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ExtensionTree;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewriter;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewritten;
use Automattic\WooCommerce\WooPaymentsPort\Scripts\ScriptParser;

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
	private const REMOVED = array( 'woocommerce-payments.php', 'includes/retired/', 'tests/fixtures/retired.php', 'tests/unit/retired/', 'client/retired-page/', 'templates/retired/', 'templates/gone.php' );

	/**
	 * A repository to hold the trees, shared by all tests of a run.
	 *
	 * @var Git|null
	 */
	private static ?Git $git = null;

	/**
	 * The parser for scripts, shared as well.
	 *
	 * @var ScriptParser|null
	 */
	private static ?ScriptParser $scripts = null;

	/**
	 * Rewrites the synthetic extension.
	 *
	 * @param array<string, string> $changes Files to add or replace first, keyed by path.
	 * @param array<string, string> $names   More names.
	 * @param Config|null           $exceptions Other exceptions than the package's.
	 */
	public static function rewrite( array $changes = array(), array $names = array(), ?Config $exceptions = null ): Rewritten {
		return ( new Rewriter( Config::read( self::PACKAGE . '/config/rewriter.json' ), self::layout(), self::PACKAGE . '/templates', self::proposer(), self::$scripts ??= new ScriptParser() ) )->rewrite( self::tree( $changes, $exceptions ), self::names( $names ) );
	}

	/**
	 * The package's config/exceptions.json with other lists.
	 *
	 * @param array<string, mixed> $lists The lists, keyed by name.
	 */
	public static function exceptions( array $lists ): Config {
		$folder = Folders::make();
		Folders::write( $folder, array( 'exceptions.json' => (string) json_encode( $lists + Json::read( self::PACKAGE . '/config/exceptions.json' ) ) ) );
		return Config::read( "$folder/exceptions.json" );
	}

	/**
	 * The parsed synthetic extension.
	 *
	 * @param array<string, string> $changes    Files to add or replace first, keyed by path.
	 * @param Config|null           $exceptions Other exceptions than the package's.
	 */
	public static function tree( array $changes = array(), ?Config $exceptions = null ): ExtensionTree {
		if ( ! self::$git ) {
			self::$git = new Git( Folders::make(), array( 'init', 'ls-tree', ...Objects::COMMANDS ) );
			self::$git->run( array( 'init', '--quiet' ) );
		}
		$objects = new Objects( self::$git );
		$files   = array();
		foreach ( $objects->write( $changes + Folders::read( self::FIXTURES . '/extension' ) ) as $path => $id ) {
			$files[ $path ] = array(
				'mode' => '100644',
				'id'   => $id,
			);
		}
		return new ExtensionTree( self::$git, $objects->tree( $files ), self::layout(), 'woocommerce-payments.php', $exceptions ?? Config::read( self::PACKAGE . '/config/exceptions.json' ) );
	}

	/**
	 * The package's config/layout.json, with the list of removed code from above and no open places.
	 */
	public static function layout_file(): string {
		$rows   = array_map(
			static fn( string $path ): array => array(
				'path'   => $path,
				'reason' => 'For the tests.',
			),
			self::REMOVED
		);
		$layout = Json::read( self::PACKAGE . '/config/layout.json' );
		$here   = array(
			'removed_from_core' => $rows,
			'open'              => array(),
		);
		return (string) json_encode( array_intersect_key( $here, $layout ) + $layout, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * The folders, with the list of removed code from above.
	 */
	public static function layout(): Layout {
		$folder = Folders::make();
		Folders::write( $folder, array( 'layout.json' => self::layout_file() ) );
		return new Layout( Config::read( "$folder/layout.json" ) );
	}

	/**
	 * The package's config/rewriter.json file.
	 */
	public static function settings(): Config {
		return Config::read( self::PACKAGE . '/config/rewriter.json' );
	}

	/**
	 * The names of the synthetic extension's classes.
	 *
	 * @param array<string, string> $more More names. An empty one says that core leaves the class out.
	 */
	public static function names( array $more = array() ): NameTable {
		$table = NameTable::from_folder( self::FIXTURES, self::settings() );
		return new NameTable( array_filter( $more ) + $table->rows, left_out: array_fill_keys( array_keys( $more, '', true ), true ) + $table->left_out );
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
