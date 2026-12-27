<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules\AssetPlaces;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * Scripts, styles, images and fonts: two settings say where they are, and they must say the same.
 */
final class AssetsTest extends TestCase {

	/** What core's build does with a file of its folder for plain scripts and styles. */
	private const CORE_BUILDS = array(
		'~^plugins/woocommerce/client/legacy/css/(.+)\.scss$~D' => 'plugins/woocommerce/assets/css/$1.css',
		'~^plugins/woocommerce/client/legacy/js/(.+\.js)$~D' => 'plugins/woocommerce/assets/js/$1',
	);

	/**
	 * Each file that has a row under "moves" is served from where core's build puts it, and an image or a font from where it is.
	 */
	public function test_the_two_settings_agree(): void {
		$file     = Config::read( TinyExtension::PACKAGE . '/config/layout.json' );
		$layout   = new Layout( $file );
		$settings = TinyExtension::settings();
		$places   = $settings->map( 'asset_places' );
		$rows     = array_map( static fn( Config $row ): string => $row->text( 'from' ), $file->rows( 'moves' ) );
		$with_row = array();
		foreach ( $rows as $from ) {
			$path = str_ends_with( $from, '/' ) ? "{$from}a/b.svg" : $from;
			$kind = current( array_filter( array_keys( $places ), static fn( string $start ): bool => str_starts_with( $path, $start ) ) );
			if ( false === $kind ) {
				continue;
			}
			$with_row[ $kind ] = true;
			$this->assertSame( preg_replace( array_keys( self::CORE_BUILDS ), array_values( self::CORE_BUILDS ), $layout->moved( $path ) ), AssetPlaces::served( $path, $settings ), $path );
		}
		$this->assertEqualsCanonicalizing( array_diff( array_keys( $places ), array( 'dist/' ) ), array_keys( $with_row ), 'Each place needs a row that puts files there. Only the client has a build of its own.' );
	}

	/**
	 * The class that the rule writes finds each kind of file, by its address and on disk.
	 */
	public function test_the_class_in_core(): void {
		defined( 'WC_PLUGIN_FILE' ) || define( 'WC_PLUGIN_FILE', '/plugins/woocommerce/woocommerce.php' );
		$folder = Folders::make();
		Folders::write( $folder, array( 'wordpress.php' => "<?php\nnamespace WCPay\\Internal\\PluginManagement;\nfunction plugins_url( \$path, \$plugin ) {\n\treturn 'https://store.test' . dirname( \$plugin ) . \"/\$path\";\n}\n" ) );
		require "$folder/wordpress.php";
		require TinyExtension::FIXTURES . '/rules/asset-places/01-the-class/after.php';
		$get_url  = new \ReflectionMethod( 'WCPay\\Internal\\PluginManagement\\AssetLocator', 'get_url' );
		$get_path = new \ReflectionMethod( 'WCPay\\Internal\\PluginManagement\\AssetLocator', 'get_path' );
		foreach (
			array(
				'dist/index.js'                           => 'assets/client/woopayments/index.js',
				'dist/'                                   => 'assets/client/woopayments/',
				'assets/css/admin.css'                    => 'assets/css/woopayments-admin.css',
				'assets/css/success.css'                  => 'assets/css/woopayments-success.css',
				'assets/fonts/WCPay.woff'                 => 'assets/fonts/WCPay.woff',
				'assets/images/cards/visa.svg'            => 'assets/images/woopayments/cards/visa.svg',
				'includes/subscriptions/assets/css/plugin-page.css' => 'assets/css/woopayments-subscriptions-plugin-page.css',
				'includes/subscriptions/assets/js/plugin-page.js' => 'assets/js/admin/woopayments-subscriptions-plugin-page.js',
				'tests/php/src/Internal/WooPayments/a.js' => 'tests/php/src/Internal/WooPayments/a.js',
			) as $file => $place
		) {
			$this->assertSame( array( "https://store.test/plugins/woocommerce/$place", "/plugins/woocommerce/$place" ), array( $get_url->invoke( null, $file ), $get_path->invoke( null, $file ) ) );
		}
	}
}
