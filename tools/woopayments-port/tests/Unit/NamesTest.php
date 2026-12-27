<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Names\TestNameProposer;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ClassDeclaration;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\PhpName;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PHPUnit\Framework\TestCase;

/**
 * The name table, and the rules that propose names.
 */
final class NamesTest extends TestCase {

	/**
	 * Classes and the names the rules give them.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function names(): array {
		return array(
			'the prefix goes, the words are joined' => array( 'includes/class-new.php', 'class WC_Payments_Fraud_Service {}', 'FraudService' ),
			'an abbreviation becomes a word'        => array( 'includes/class-new.php', 'class WC_Payments_API_Client {}', 'ApiClient' ),
			'a word from the list of words'         => array( 'includes/class-new.php', 'class WC_Payments_PM_Map {}', 'PaymentMethodMap' ),
			'the folder becomes the namespace'      => array( 'includes/fraud-tools/class-new.php', 'class WC_Payments_Rule {}', 'FraudTools\\Rule' ),
			'a REST controller'                     => array( 'includes/admin/class-new.php', 'class WC_REST_Payments_Refunds_Controller {}', 'RestApi\\RefundsRestController' ),
			'a namespace from the list'             => array( 'includes/class-new.php', "namespace WCPay\\Payment_Methods;\nclass Bank_Transfer {}", 'PaymentMethods\\BankTransfer' ),
			'a name without underscores stays'      => array( 'src/Internal/Service/New.php', "namespace WCPay\\Internal\\Service;\nclass RefundService {}", 'Service\\RefundService' ),
		);
	}

	/**
	 * The rules name a class.
	 *
	 * @dataProvider names
	 * @param string $path     The file of the class.
	 * @param string $code     Its code.
	 * @param string $expected The new name.
	 */
	public function test_rules( string $path, string $code, string $expected ): void {
		$table   = TinyExtension::names();
		$missing = $table->missing( TinyExtension::tree( array( $path => "<?php\n$code\n" ) ) );
		$this->assertCount( 1, $missing );
		$row = array(
			'name' => $expected,
			'file' => $path,
			'how'  => 'rules',
		);
		$this->assertSame( array( $missing[0]->name => $row ), TinyExtension::proposer()->propose( $missing, $table ) );
	}

	/**
	 * Two classes cannot get the same name. The message says where a name by hand goes, as for a test.
	 */
	public function test_a_taken_name_stops_the_run(): void {
		$table   = TinyExtension::names();
		$missing = $table->missing( TinyExtension::tree( array( 'includes/class-new.php' => "<?php\nnamespace WCPay;\nclass Account {}\n" ) ) );
		$this->expectException( Stopped::class );
		$this->expectExceptionMessageMatches( '~the name Account, which WC_Payments_Account already has\. Name it by hand: .* goes into trunk first, in a pull request of its own~' );
		TinyExtension::proposer()->propose( $missing, $table );
	}

	/**
	 * Two files may give a class the same name, because two ports made side by side can both need it.
	 */
	public function test_table_files_add_up(): void {
		$folder = $this->folder_with(
			array(
				'name-table.json'      => array( 'A' => 'First' ),
				'name-table-pr-1.json' => array( 'B' => 'Second' ),
				'name-table-pr-2.json' => array( 'B' => 'Second' ),
			)
		);
		$this->assertSame(
			array(
				'B' => 'Second',
				'A' => 'First',
			),
			NameTable::from_folder( $folder, TinyExtension::settings() )->rows
		);
	}

	/**
	 * Which names wait for approval: every product class whose row does not say `true`, also when the row has a full name. Tests
	 * do not wait. A file in a folder below is no part of the table.
	 */
	public function test_names_that_wait(): void {
		$folder = $this->folder_with(
			array(
				'name-table.json'      => array(
					'A' => 'First',
					'B' => '\\Automattic\\WooCommerce\\Internal\\Full',
					'C' => '\\Automattic\\WooCommerce\\Tests\\Internal\\WooPayments\\FirstTest',
				),
				'name-table-pr-1.json' => array(
					'A' => 'First',
					'D' => 'Second',
				),
				'old/name-table.json'  => array( 'A' => 'Other' ),
			)
		);
		$table  = NameTable::from_folder( $folder, TinyExtension::settings() );
		$this->assertSame( 'First', $table->rows['A'] );
		$this->assertEqualsCanonicalizing( array( 'A', 'B', 'D' ), $table->waiting );
		// One row with an approval does not speak for another one without.
		$file = "$folder/name-table.json";
		file_put_contents( $file, str_replace( '"name": "First"', '"approved": true, "name": "First"', (string) file_get_contents( $file ) ) );
		$this->assertContains( 'A', NameTable::from_folder( $folder, TinyExtension::settings() )->waiting );
	}

	/**
	 * Two files that name a class differently stop the run, and the message has both.
	 */
	public function test_two_names_for_a_class_stop_the_run(): void {
		$folder = $this->folder_with(
			array(
				'name-table.json'      => array( 'A' => 'First' ),
				'name-table-pr-1.json' => array( 'B' => 'Second' ),
				'name-table-pr-2.json' => array( 'B' => 'Other' ),
			)
		);
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'Two files name B differently: name-table-pr-1.json says Second, name-table-pr-2.json says Other' );
		NameTable::from_folder( $folder, TinyExtension::settings() );
	}

	/**
	 * A new name that PHP would not take stops the run.
	 */
	public function test_a_name_that_is_not_one_stops_the_run(): void {
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'name-table.json: the new name of A is not a class name' );
		NameTable::from_folder( $this->folder_with( array( 'name-table.json' => array( 'A' => 'Not-a-name' ) ) ), TinyExtension::settings() );
	}

	/**
	 * Every row of the package's own tables says how it came about, and that is true: a row "by hand" has a reason and is
	 * not what the rules give, a row "left out" is for a file that core does not get, and any other row is exactly what they give
	 * for the class and its file.
	 */
	public function test_the_real_table_is_what_it_says(): void {
		$files   = array_merge( (array) glob( TinyExtension::PACKAGE . '/data/name-table*.json' ), array( TinyExtension::FIXTURES . '/name-table.json' ) );
		$table   = NameTable::from_folder( TinyExtension::PACKAGE . '/data', TinyExtension::settings() );
		$tests   = new TestNameProposer( 'Automattic\\WooCommerce\\Tests\\Internal\\WooPayments' );
		$product = array();
		foreach ( array( 'name-table-history-rows.json', 'name-table.json' ) as $file ) {
			foreach ( (array) Json::read( TinyExtension::PACKAGE . "/data/$file" )['classes'] as $old => $row ) {
				$product[ is_array( $row ) && is_string( $row['file'] ) ? $row['file'] : '' ] = (string) $old;
			}
		}
		foreach ( $files as $file ) {
			$layout  = str_contains( (string) $file, 'fixtures' ) ? TinyExtension::layout() : new Layout( Config::read( TinyExtension::PACKAGE . '/config/layout.json' ) );
			$classes = Json::read( (string) $file )['classes'];
			$this->assertIsArray( $classes );
			foreach ( $classes as $old => $row ) {
				$this->assertIsArray( $row );
				$this->assertIsString( $row['file'] );
				$this->assertSame( $layout->is_removed( $row['file'] ), NameTable::LEFT_OUT === $row['how'], "$old: config/layout.json and the table do not agree whether core leaves out {$row['file']}." );
				if ( NameTable::LEFT_OUT === $row['how'] ) {
					$this->assertSame( array( 'file', 'how' ), array_keys( $row ), "$old has no name in core." );
					continue;
				}
				$rules = str_starts_with( $row['file'], 'tests/' ) ? $tests->name( $row['file'], $product, $table ) : self::by_the_rules( (string) $old, $row['file'] );
				if ( 'by hand' === $row['how'] ) {
					$this->assertNotSame( $rules, $row['name'], "$old is by hand, but the rules give the same name." );
					$this->assertNotEmpty( $row['why'] ?? '', "$old needs a reason." );
				} else {
					$this->assertSame( array( 'rules', $rules ), array( $row['how'], $row['name'] ), "$old in " . basename( (string) $file ) );
					$this->assertArrayNotHasKey( 'why', $row );
				}
			}
		}
	}

	/**
	 * The table file has one line for each class, and reading it gives the same names.
	 */
	public function test_the_file_format(): void {
		$rows   = array(
			'WCPay\\A_B' => array(
				'name' => 'Sub\\AB',
				'file' => 'includes/class-a-b.php',
				'how'  => 'rules',
			),
		);
		$folder = Folders::make();
		Folders::write( $folder, array( 'name-table.json' => NameTable::file( TinyExtension::ROOT, 'Test.', $rows ) ) );
		$this->assertStringContainsString( "\n\t\t\"WCPay\\\\A_B\": { \"name\": \"Sub\\\\AB\", \"file\": \"includes/class-a-b.php\", \"how\": \"rules\" }\n", (string) file_get_contents( "$folder/name-table.json" ) );
		$this->assertSame( array( 'WCPay\\A_B' => 'Sub\\AB' ), NameTable::from_folder( $folder, TinyExtension::settings() )->rows );
	}

	/**
	 * What the rules give for a class, or nothing when they find no usable name.
	 *
	 * @param string $old  Old class name.
	 * @param string $path Its file.
	 */
	private static function by_the_rules( string $old, string $path ): string {
		$node  = new Class_( PhpName::short( $old ) );
		$class = new ClassDeclaration( $old, $path, $node, new Identifier( PhpName::short( $old ) ), $node );
		try {
			return TinyExtension::proposer()->propose( array( $class ), new NameTable( array() ) )[ $old ]['name'];
		} catch ( Stopped ) {
			return '';
		}
	}

	/**
	 * A folder with table files.
	 *
	 * @param array<string, array<string, string>> $files New names keyed by old name, keyed by file name.
	 */
	private function folder_with( array $files ): string {
		$folder = Folders::make();
		foreach ( $files as $file => $names ) {
			$rows = array_map(
				static fn( string $name ): array => array(
					'name' => $name,
					'file' => 'a.php',
					'how'  => 'rules',
				),
				$names
			);
			Folders::write( $folder, array( $file => NameTable::file( TinyExtension::ROOT, 'Test.', $rows ) ) );
		}
		return $folder;
	}
}
