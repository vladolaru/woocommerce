<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewritten;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * Classes that core leaves out on purpose: what the name table says of them, and what becomes of code that uses one.
 */
final class LeftOutClassesTest extends TestCase {

	/** A carried file. */
	private const FILE = 'includes/class-wc-payments.php';

	/**
	 * Such a class gets no name, no row and no alias. Its file is not converted, so nothing in it can stop a run, and the same
	 * goes for a test.
	 */
	public function test_it_needs_nothing(): void {
		$odd    = array(
			'includes/retired/class-wc-payments-retired.php' => "<?php\nclass WC_Payments_Retired {\n\tfunction a( \$b ) {\n\t\treturn WCPAY_ABSPATH . \$b;\n\t}\n}\n",
			'tests/unit/retired/test-odd.php' => "<?php\nclass Odd_One {}\nclass Odd_Two {}\n",
		);
		$result = TinyExtension::rewrite( $odd );
		$this->assertSame( array(), $result->proposed );
		$this->assertNotContains( 'WC_Payments_Retired', $result->classes );
		$this->assertStringNotContainsString( 'Retired', TinyExtension::contents( $result )['plugins/woocommerce/src/Internal/WooPayments/Legacy/OldNames.php'] );
		$this->assertSame( array(), array_intersect_key( $result->edits, $odd ) );
		$this->assertArrayHasKey( 'plugins/woocommerce/includes/woopayments/retired/class-wc-payments-retired.php', $result->kept );
	}

	/**
	 * The name table and the list of files must say the same. The message has the row.
	 */
	public function test_the_table_must_say_so(): void {
		$tree  = TinyExtension::tree();
		$table = TinyExtension::names();
		$stops = static function ( NameTable $table ) use ( $tree ): string {
			try {
				$table->must_agree( $tree );
				return '';
			} catch ( Stopped $e ) {
				return $e->getMessage();
			}
		};
		$row   = '"WC_Payments_Retired": { "file": "includes/retired/class-wc-payments-retired.php", "how": "left out" }';
		$this->assertSame( '', $stops( $table ) );
		$this->assertStringEndsWith( "has to be:\n$row", $stops( new NameTable( $table->rows ) ) );
		$this->assertStringEndsWith( "has to be:\n$row", $stops( new NameTable( $table->rows + array( 'WC_Payments_Retired' => 'Retired' ) ) ) );
		$this->assertStringContainsString( 'says that core leaves out WC_Payments_Account, but core gets includes/class-wc-payments-account.php', $stops( new NameTable( $table->rows, left_out: $table->left_out + array( 'WC_Payments_Account' => true ) ) ) );
		// More rows do not make it forget.
		$this->assertSame(
			'',
			$stops(
				$table->with(
					array(
						'WC_New' => array(
							'name' => 'Fresh',
							'file' => 'a.php',
							'how'  => 'rules',
						),
					)
				)
			)
		);
	}

	/**
	 * The conversion asks for the row too. A class that core gets from another file is not left out.
	 */
	public function test_the_table_is_checked(): void {
		$copy = "<?php\nclass WC_Payments_Account {}\n";
		$this->assertSame( array(), TinyExtension::rewrite( array( 'includes/retired/class-copy.php' => $copy ) )->proposed );
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( '"WC_Payments_Other": { "file": "includes/retired/class-other.php", "how": "left out" }' );
		TinyExtension::rewrite( array( 'includes/retired/class-other.php' => "<?php\nclass WC_Payments_Other {}\n" ) );
	}

	/**
	 * A class counts as the extension's own because of its row, also when its name does not show it.
	 */
	public function test_a_name_without_our_prefix(): void {
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'This uses the class Odd_One, and no file that core carries declares it.' );
		TinyExtension::rewrite(
			array(
				'includes/retired/class-odd.php' => "<?php\nclass Odd_One {}\n",
				self::FILE                       => "<?php\nclass WC_Payments {\n\tfunction a() {\n\t\tnew Odd_One();\n\t}\n}\n",
			),
			array( 'Odd_One' => '' )
		);
	}

	/**
	 * What core gets when each use has a row. The import of the class is the last one, and the one that another rule adds behind
	 * it stays. Nothing that a rule would do with the old lines reaches core.
	 */
	public function test_what_core_gets(): void {
		$code   = "<?php\nuse WC_Payments_Account;\nuse WC_Payments_Retired;\n\nclass WC_Payments {\n\tfunction a( \$b ) {\n\t\tnew WC_Logger();\n\t\t( new WC_Payments_Retired() )->run( WC_Payments_Account::class, __( 'A', 'woocommerce-payments' ) );\n\t\treturn \$b;\n\t}\n}\n";
		$result = $this->rewrite(
			$code,
			array(
				$this->row( array( 'use WC_Payments_Retired;' ), array() ),
				$this->row( array( "( new WC_Payments_Retired() )->run( WC_Payments_Account::class, __( 'A', 'woocommerce-payments' ) );", 'return $b;' ), array( 'if ( $b ) {', "\t\$b = 1;", '}', '', 'return $b;' ) ),
			)
		);
		$text   = TinyExtension::contents( $result )['plugins/woocommerce/src/Internal/WooPayments/WooPayments.php'];
		$this->assertStringContainsString( "WooPayments;\n\nuse Automattic\\WooCommerce\\Internal\\WooPayments\\Account;\nuse WC_Logger;\n\nclass WooPayments {\n\tfunction a( \$b ) {\n\t\tnew WC_Logger();\n\t\tif ( \$b ) {\n\t\t\t\$b = 1;\n\t\t}\n\n\t\treturn \$b;\n\t}\n}\n", $text );
		$this->assertSame( array(), $result->broken );
	}

	/**
	 * A use that no row covers stops the run, and the message says what a person can do. So does a line that a later change of
	 * the extension writes another way, the same lines a second time, and the same line in another file.
	 */
	public function test_a_use_without_a_row(): void {
		$row = $this->row( array( 'new WC_Payments_Retired();' ), array() );
		foreach ( array(
			"\t\tnew WC_Payments_Retired( 1 );\n"        => array( 4 ),
			"\t\treturn new WC_Payments_Retired();\n"    => array( 4 ),
			"\t\tnew WC_Payments_Retired();\n\t\tnew WC_Payments_Retired();\n" => array( 5 ),
			"\t\tnew WC_Payments_Retired();\n\t\t\$b;\n" => array(),
		) as $lines => $expected ) {
			$found = array();
			try {
				$this->rewrite( "<?php\nclass WC_Payments {\n\tfunction a( \$b ) {\n$lines\t}\n}\n", array( $row ) );
			} catch ( Stopped $e ) {
				preg_match_all( '/ line (\d+): .*\n  This uses the class WC_Payments_Retired, .* Core leaves this class out on purpose\. .* "left_out_classes" in config\/exceptions\.json\./', $e->getMessage(), $found );
				$found = array_map( 'intval', $found[1] );
			}
			$this->assertSame( $expected, $found, $lines );
		}
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'includes/b.php line 2: new WC_Payments_Retired();' );
		TinyExtension::rewrite( array( 'includes/b.php' => "<?php\nnew WC_Payments_Retired();\n" ), array(), TinyExtension::exceptions( array( 'left_out_classes' => array( $row ) ) ) );
	}

	/**
	 * The list is not a way to change other code of the extension.
	 */
	public function test_a_row_for_other_code(): void {
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'names no class that core leaves out. The list is only for those. Its lines begin with: function a() {}' );
		$this->rewrite( "<?php\nclass WC_Payments {\n\tfunction a() {}\n}\n", array( $this->row( array( 'function a() {}' ), array( 'function b() {}' ) ) ) );
	}

	/**
	 * A name that does no harm is listed for a person: in a comment, in a text, or in an import that nothing uses. A longer name
	 * is another one.
	 */
	public function test_what_is_only_named(): void {
		$code = "<?php\nuse WC_Payments_Retired;\n\n/** Like WC_Payments_Retired. */\nclass WC_Payments {\n\t// WC_Payments_Retired_Too, and nothing_of_WC_Payments_Retired.\n\tconst A = 'Call WC_Payments_Retired::a().';\n\t// Goes: WC_Payments_Retired.\n}\n";
		$this->assertSame(
			array(
				array( self::FILE, 2, 'use WC_Payments_Retired;', 'names a class that core leaves out: WC_Payments_Retired' ),
				array( self::FILE, 4, '/** Like WC_Payments_Retired. */', 'names a class that core leaves out: WC_Payments_Retired' ),
				array( self::FILE, 7, "const A = 'Call WC_Payments_Retired::a().';", 'names a class that core leaves out: WC_Payments_Retired' ),
			),
			array_map( 'array_values', $this->rewrite( $code, array( $this->row( array( '// Goes: WC_Payments_Retired.' ), array() ) ) )->broken )
		);
	}

	/**
	 * A row of the list.
	 *
	 * @param list<string> $lines   The lines of the extension.
	 * @param list<string> $instead What core has.
	 * @return array<string, mixed>
	 */
	private function row( array $lines, array $instead ): array {
		return array(
			'file'    => self::FILE,
			'lines'   => $lines,
			'instead' => $instead,
			'reason'  => 'For the test.',
		);
	}

	/**
	 * Rewrites the synthetic extension with other code in one file.
	 *
	 * @param string                     $code The code.
	 * @param list<array<string, mixed>> $rows The rows of "left_out_classes".
	 */
	private function rewrite( string $code, array $rows ): Rewritten {
		return TinyExtension::rewrite( array( self::FILE => $code ), array(), TinyExtension::exceptions( array( 'left_out_classes' => $rows ) ) );
	}
}
