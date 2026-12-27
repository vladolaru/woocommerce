<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Converter;
use Automattic\WooCommerce\WooPaymentsPort\Git\Core;
use Automattic\WooCommerce\WooPaymentsPort\Git\Extension;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameProposer;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewriter;
use Automattic\WooCommerce\WooPaymentsPort\Scripts\ScriptParser;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * The other tests use made-up code. This one rewrites one commit of the real extension.
 */
final class RealExtensionTest extends TestCase {

	/**
	 * The commit in config/extension.json becomes the tree that stands there.
	 */
	public function test_the_known_result(): void {
		$clone = (string) getenv( 'WOOPAYMENTS_PORT_EXTENSION' );
		if ( '' === $clone ) {
			$this->markTestSkipped( 'NOT CHECKED WITH THE REAL EXTENSION. Set WOOPAYMENTS_PORT_EXTENSION to the full path of a clone of it. The test only reads there.' );
		}
		$folder   = TinyExtension::PACKAGE;
		$known    = Config::read( "$folder/config/extension.json" )->map( 'known_result' );
		$settings = Config::read( "$folder/config/rewriter.json" );
		$layout   = new Layout( Config::read( "$folder/config/layout.json" ) );
		$proposer = new NameProposer( Config::read( "$folder/config/names.json" ), $layout, $settings->texts( 'old_namespaces' ) );
		$rewriter = new Rewriter( $settings, $layout, "$folder/templates", $proposer, new ScriptParser() );
		$core     = Folders::make();
		shell_exec( 'git init -q ' . escapeshellarg( $core ) );
		$objects   = ( new Core( $core ) )->objects;
		$converter = new Converter( ( new Extension( $clone, $clone, 'develop', '' ) )->git, $rewriter, $layout, $settings->text( 'main_file' ), Config::read( "$folder/config/exceptions.json" ) );
		$this->assertSame( $known['tree'], $objects->tree( $converter->convert( $known['commit'], NameTable::from_folder( "$folder/data", $settings ), $objects )->files ) );
	}
}
