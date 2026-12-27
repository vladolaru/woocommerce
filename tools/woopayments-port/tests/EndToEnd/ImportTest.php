<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Import\ImportCommand;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Scenario;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * The first import, from the command to the merge. Goes away with src/Import, once the import is in core.
 */
final class ImportTest extends ScenarioTestCase {

	/** Core path of the synthetic class that core removes. */
	private const REMOVED = 'plugins/woocommerce/src/Internal/WooPayments/Retired/Retired.php';

	/**
	 * Makes the repositories, with nothing of the extension in core.
	 */
	protected function setUp(): void {
		$this->on = new Scenario();
	}

	/**
	 * The four parts of the import, with authors and dates, and without the code that core removes.
	 */
	public function test_the_import(): void {
		$facts = $this->facts( ExitCode::OK, 'import' );
		$this->assertSame( array( 2, 0, array( self::REMOVED ) ), array( $facts['commits_in_history'], $facts['commits_after_base'], $facts['removed'] ) );
		$this->assertSame( "Finish the WooPayments import\nApply the WooPayments import rules\nAdd the code (https://redirect.github.com/Automattic/woocommerce-payments/pull/2)\nStart (https://redirect.github.com/Automattic/woocommerce-payments/issues/1)", $this->on->git( 'log', '--format=%s', 'woopayments-import' ) );
		$this->assertSame( 'Ext Author <author@example.invalid> 1700000120 +0100, Ext Merger <merger@example.invalid> 1700000121 +0200', $this->people( 'woopayments-import~2' ) );
		foreach ( array( 'woopayments-import~1', 'woopayments-import' ) as $own ) {
			$this->assertSame( 'WooPayments import <woopayments-import@woocommerce.invalid> 1700000121 +0200, WooPayments import <woopayments-import@woocommerce.invalid> 1700000121 +0200', $this->people( $own ) );
		}
		$this->assertStringContainsString( "layout.json. Files: 1.\n\nWooPayments-Import: removals {$this->on->commits['base']}\nWooPayments-Tool: woopayments-port ", $this->on->git( 'log', '-1', '--format=%B', 'woopayments-import' ) );
		$this->assertStringContainsString( 'class WC_Payments_Account', $this->on->git( 'show', 'woopayments-import~2:' . self::ACCOUNT ), 'The history has the contents as they were written.' );
		$this->assertStringContainsString( 'class Account', $this->on->git( 'show', 'woopayments-import~1:' . self::ACCOUNT ) );
		$this->assertSame( '', $this->on->git( 'diff', '--name-status', '--diff-filter=ADR', 'woopayments-import~2', 'woopayments-import~1', '--', ':!*/Legacy/*' ), 'The rules move no file.' );
		$this->assertSame( 'D	' . self::REMOVED, $this->on->git( 'diff', '--name-status', 'woopayments-import~1', 'woopayments-import' ) );
		foreach ( explode( "\n", $this->on->git( 'rev-list', 'woopayments-import' ) ) as $commit ) {
			$this->tool( ExitCode::OK, 'verify', $commit );
		}
		$this->assertSame( $facts['last_commit'], $this->facts( ExitCode::OK, 'import', '--branch', 'other', '--dry-run' )['last_commit'], 'The same input gives the same commits.' );
	}

	/**
	 * `verify` on the merge of the import: it is right only when it brings in the tool's import and nothing else. Both commands
	 * leave content, branches, settings and working files in the clone of the extension as they were.
	 */
	public function test_the_merge_of_the_import(): void {
		$clone = Folders::read( $this->on->clone );
		$this->tool( ExitCode::OK, 'import' );
		$merge = array( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import WooPayments' );
		$this->on->git( ...array( ...$merge, 'woopayments-import' ) );
		$output = $this->tool( ExitCode::OK, 'verify', 'HEAD' );
		$this->assertStringStartsWith( 'This check makes the whole import again. The first one after an update of the tool, of PHP or of TypeScript converts everything again, which takes about 20 minutes.', $output );
		$this->assertStringContainsString( "Identical to the tool's output", $output );
		$this->assertSame( $clone, Folders::read( $this->on->clone ) );

		// A line that the merge itself changes, in a file of the import and in a file of core.
		foreach ( array( self::ACCOUNT, 'plugins/woocommerce/woocommerce.php' ) as $path ) {
			$good = (string) file_get_contents( "{$this->on->core}/$path" );
			file_put_contents( "{$this->on->core}/$path", "$good// Slipped in.\n" );
			$this->on->git( 'commit', '-q', '-a', '--amend', '--no-edit' );
			$facts = $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' );
			$this->assertSame( array( $path ), $facts['differences'] );
			file_put_contents( "{$this->on->core}/$path", $good );
			$this->on->git( 'commit', '-q', '-a', '--amend', '--no-edit' );
		}

		// Another commit in the place of the import's last one, with the same message. The text names 20 of its 21 files.
		$right = $this->on->git( 'rev-parse', 'woopayments-import' );
		$this->on->git( 'switch', '-q', 'woopayments-import' );
		$slipped = array_map( static fn( int $number ): string => "plugins/woocommerce/woopayments/z-$number.txt", range( 11, 30 ) );
		Folders::write( $this->on->core, array( self::ACCOUNT => "<?php\n" ) + array_fill_keys( $slipped, "Slipped in.\n" ) );
		$this->on->git( 'add', 'plugins' );
		$this->on->git( 'commit', '-q', '--amend', '--no-edit' );
		$this->on->git( 'switch', '-q', '-c', 'forged', 'trunk^1' );
		$this->on->git( ...array( ...$merge, 'woopayments-import' ) );
		$forged = $this->on->git( 'rev-parse', 'HEAD^2' );
		$output = $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->assertStringContainsString( "Problem: The import that was merged ends with $forged, made by " . Toolkit::VERSION . '. The tool in this checkout, ' . Toolkit::VERSION . ", makes $right.\nFiles that differ: 21\n  " . self::ACCOUNT . "\n", $output );
		$this->assertStringContainsString( "\n  $slipped[18]\n  and 1 more; --json lists all\n", $output );
		$this->assertSame( array( self::ACCOUNT, ...$slipped ), $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' )['other_files'] );
		$this->assertStringContainsString( 'The merge adds nothing of its own, but what it brings in is not what this tool makes', $output );
		$this->assertStringNotContainsString( "tool's output", $output );

		// A part that the import does not have.
		$this->on->git( 'commit', '-q', '--allow-empty', '-m', "Something\n\nWooPayments-Import: other {$this->on->commits['base']}" );
		$this->assertStringContainsString( 'the part "other" of the import, which does not exist', $this->tool( ExitCode::STOPPED, 'verify', 'HEAD' ) );
	}

	/**
	 * The import can still be checked from a trunk that has ports. The names that they brought say nothing about approval, and
	 * they do not make the import a wrong one.
	 */
	public function test_the_merge_of_the_import_after_a_port(): void {
		$this->tool( ExitCode::OK, 'import' );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import WooPayments', 'woopayments-import' );
		$merge = $this->on->git( 'rev-parse', 'HEAD' );
		$this->on->git( 'switch', '-q', '-c', 'work' );
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->assertStringNotContainsString( 'approved', $this->content( 'tools/woopayments-port/data/name-table-pr-4.json' ) );
		$this->assertTrue( $this->facts( ExitCode::OK, 'verify', $merge )['identical'] );
	}

	/**
	 * No port can come before the import. A name in the file of one, that nobody approved, counts there like any other: `verify`
	 * finds it on the merge, as `import` does.
	 */
	public function test_a_name_of_a_port_before_the_import(): void {
		$this->tool( ExitCode::OK, 'import' );
		$row = array(
			'name' => 'Later',
			'file' => 'includes/class-wc-payments-later.php',
			'how'  => 'rules',
		);
		$this->on->commit( $this->on->core, 'Slip in a name', array( 'tools/woopayments-port/data/name-table-pr-9.json' => NameTable::file( TinyExtension::ROOT, '', array( 'WC_Payments_Later' => $row ) ) ) );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import WooPayments', 'woopayments-import' );
		foreach ( array( array( ExitCode::STOPPED, 'import', '--branch', 'other' ), array( ExitCode::FINDINGS, 'verify', 'HEAD' ) ) as $call ) {
			$this->assertStringContainsString( 'Names that wait for approval: 1.', $this->tool( ...$call ) );
		}
	}

	/**
	 * The merge of the import must have no conflict at all. Nothing is a right merge then: not what git leaves behind, and not
	 * what a person makes of it.
	 *
	 * @dataProvider files_in_the_way
	 * @param string $path   A file of the import.
	 * @param string $core   What core has there.
	 * @param string $person What a person makes of the two.
	 */
	public function test_a_conflict_in_the_merge_of_the_import( string $path, string $core, string $person ): void {
		$this->on->set( 'import_tip', $this->on->commit( $this->on->extension, 'Add a picture (#8)', array( 'assets/a.png' => "\x89PNG\0\1extension" ) ) );
		$this->name_the_new_class();
		$this->on->commit( $this->on->core, 'In the way', array( $path => $core ) );
		$this->tool( ExitCode::OK, 'import' );
		$parents = array( $this->on->git( 'rev-parse', 'HEAD' ), $this->on->git( 'rev-parse', 'woopayments-import' ) );
		$tree    = substr( $this->on->process( array( 'git', '-C', $this->on->core, 'merge-tree', '--write-tree', '--allow-unrelated-histories', ...$parents ) )[2], 0, 40 );
		$this->on->git( 'merge', '-q', '--ff-only', $this->on->git( 'commit-tree', $tree, '-p', $parents[0], '-p', $parents[1], '-m', 'Import WooPayments' ) );
		foreach ( array( null, $person ) as $content ) {
			if ( null !== $content ) {
				$this->change( $path, $content );
			}
			$facts = $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' );
			$this->assertSame( array( false, array( $path ) ), array( $facts['identical'], $facts['conflicts'] ) );
			$output = $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
			$this->assertStringContainsString( 'Problem: The merge of the import must have no conflict, and this one has.', $output );
			$this->assertStringContainsString( "These files had a conflict. Read them: $path\n", $output );
			$this->assertStringNotContainsString( "The files are the tool's output", $output );
		}
	}

	/**
	 * A picture, where git keeps core's and leaves no marks, and a class.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function files_in_the_way(): array {
		return array(
			'a picture' => array( 'plugins/woocommerce/woopayments/assets/a.png', "\x89PNG\0\1core", "\x89PNG\0\1extension" ),
			'a class'   => array( self::ACCOUNT, "<?php\n// Core's own.\n", "<?php\n// Both.\n" ),
		);
	}

	/**
	 * Carried code that uses what core does not carry stops the import, and a practice one too. `doctor` and the dry run
	 * show the place.
	 */
	public function test_code_that_uses_a_missing_name_stops_the_import(): void {
		$path = 'includes/wcpay-functions.php';
		$tip  = $this->on->commit( $this->on->extension, 'Use retired code (#8)', array( $path => file_get_contents( "{$this->on->extension}/$path" ) . "\nnew \\WC_Payments_Retired();\n" ) );
		$this->on->set( 'import_tip', $tip );
		$this->name_the_new_class();
		foreach ( array( array( ExitCode::STOPPED, 'import' ), array( ExitCode::STOPPED, 'import', '--practice' ), array( ExitCode::STOPPED, 'import', '--dry-run' ), array( ExitCode::STOPPED, 'rewrite', $tip ), array( ExitCode::OK, 'doctor' ) ) as $call ) {
			$output = $this->tool( ...$call );
			$this->assertStringContainsString( "$path line 17: new \\WC_Payments_Retired();\n", $output );
			$this->assertStringContainsString( 'This uses the class WC_Payments_Retired, and no file that core carries declares it.', $output );
		}
		$this->assertSame( '', $this->on->git( 'branch', '--list', 'woopayments-import' ) );
	}

	/**
	 * Converting the history takes long. A row that is missing at the import tip stops the import before that, a dry run and one
	 * for practice too, and `doctor` says the same. Each proposed row is shown for the file that it belongs in.
	 */
	public function test_missing_rows_stop_the_import_first(): void {
		$path = 'includes/wcpay-functions.php';
		$code = (string) file_get_contents( "{$this->on->extension}/$path" );
		$test = 'tests/unit/test-class-wc-payments-fee-service.php';
		$this->on->commit( $this->on->extension, 'Test the service (#8)', array( $test => "<?php\n/**\n * Tests.\n */\n\nclass WC_Payments_Fee_Service_Test extends WCPAY_UnitTestCase {\n}\n" ) );
		$tips = array(
			$this->on->commit( $this->on->extension, 'Use another way (#9)', array( $path => "$code\nrequire \$anything;\n" ) ) => array( "$path line 17: require \$anything;\n" ),
			$this->on->commit( $this->on->extension, 'Take it back (#10)', array( $path => $code ) ) => array(
				"For data/name-table.json:\n",
				"\n\t\t\"WC_Payments_Fee_Service\": { \"name\": \"FeeService\"",
				"For data/name-table-tests.json:\n",
				"\n\t\t\"WC_Payments_Fee_Service_Test\": { \"name\": \"\\\\Automattic\\\\WooCommerce\\\\Tests\\\\Internal\\\\WooPayments\\\\FeeServiceTest\"",
			),
		);
		foreach ( $tips as $tip => $places ) {
			$this->on->set( 'import_tip', $tip );
			foreach ( array( array( 'import', '--dry-run' ), array( 'import', '--practice' ), array( 'import', '--practice', '--dry-run' ), array( 'import' ), array( 'doctor' ) ) as $call ) {
				$output = (string) preg_replace( '/^ {9}/m', '', $this->tool( array( 'doctor' ) === $call ? ExitCode::OK : ExitCode::STOPPED, ...$call ) );
				foreach ( $places as $place ) {
					$this->assertStringContainsString( $place, $output );
				}
				$this->assertSame( count( $call ) > 1, str_contains( $output, 'The import stops here, before it converts the history.' ) );
			}
		}
		$this->assertSame( array(), glob( $this->on->environment['WOOPAYMENTS_PORT_WORKSHOP'] . '/*/converted' ), 'The import converted nothing.' );
	}

	/**
	 * `doctor` only looks. In a fresh clone it leaves no new file or folder: not in core, not in the clone of the extension, not in
	 * the home folder and not in the folder for temporary files.
	 */
	public function test_doctor_creates_nothing(): void {
		$patch = $this->on->git_in( $this->on->extension, 'diff', $this->on->commits['account'], $this->on->commits['base'] ) . "\n";
		$this->on->commit( $this->on->core, 'Ask for a change', array( 'tools/woopayments-port/prerequisites/01.patch' => $patch ) );
		$this->on->set( 'prerequisites', array( 'prerequisites/01.patch' ) );
		$all   = dirname( $this->on->core );
		$fresh = "$all/fresh";
		$this->on->git_in( $all, 'clone', '-q', '--no-local', $this->on->core, $fresh ); // Without the objects that nothing uses.
		symlink( (string) realpath( TinyExtension::PACKAGE . '/vendor' ), "$fresh/tools/woopayments-port/vendor" );
		symlink( Scenario::node_modules(), "$fresh/node_modules" );
		foreach ( array( 'home', 'temporary' ) as $folder ) {
			mkdir( "$all/$folder" );
		}
		unset( $this->on->environment['WOOPAYMENTS_PORT_WORKSHOP'], $this->on->environment['XDG_CACHE_HOME'] );
		$this->on->environment = array(
			'HOME'   => "$all/home",
			'TMPDIR' => "$all/temporary",
		) + $this->on->environment;

		$before = array( Folders::names( $all ), Folders::read( $all ) );

		[ $status, $output ] = $this->on->process( array( PHP_BINARY, "$fresh/tools/woopayments-port/bin/woopayments-port", 'doctor' ) );
		$this->assertSame( ExitCode::OK, $status, $output );
		$this->assertStringNotContainsString( 'The import cannot run yet.', $output );
		$this->assertSame( $before, array( Folders::names( $all ), Folders::read( $all ) ) );
	}

	/**
	 * A row that only an older commit needs shows late. The message names the commit and the quick ways to go on.
	 */
	public function test_a_missing_row_of_an_older_commit(): void {
		$path  = 'includes/wcpay-functions.php';
		$code  = (string) file_get_contents( "{$this->on->extension}/$path" );
		$older = $this->on->commit( $this->on->extension, 'Use another way (#8)', array( $path => "$code\nrequire \$anything;\n" ) );
		$this->on->set( 'import_tip', $this->on->commit( $this->on->extension, 'Take it back (#9)', array( $path => $code ) ) );
		$this->name_the_new_class();
		$this->assertStringNotContainsString( 'The import cannot run yet.', $this->tool( ExitCode::OK, 'doctor' ) );
		$output = $this->tool( ExitCode::STOPPED, 'import', '--dry-run' );
		$this->assertStringContainsString( "At the extension commit $older: The tool has no rule for the code in 1 places", $output );
		$this->assertStringContainsString( '`doctor` names the rows that the import tip needs, in seconds. An older commit can need more,', $output );
		$this->assertStringContainsString( "To try a row on this one, in seconds: rewrite $older\n", $output );
	}

	/**
	 * An import for practice goes on where the real one stops, and nothing takes it for the real one.
	 */
	public function test_practice(): void {
		$list = 'tools/woopayments-port/config/exceptions.json';
		$line = "return 'US';";
		$rows = array(
			array(
				'file'    => 'includes/class-wc-payments-account.php',
				'line'    => $line,
				'reason'  => 'Core knows better.',
				'in_core' => 'wrong',
			),
		);
		$this->on->commit( $this->on->core, 'Mark a line', array( $list => (string) json_encode( array( 'paths' => $rows ) + (array) json_decode( $this->content( $list ), true ) ) ) );
		$this->tool( ExitCode::STOPPED, 'import' );
		$real = $this->facts( ExitCode::FINDINGS, 'import', '--dry-run' )['last_commit'];

		$this->assertStringContainsString( 'THIS IS FOR PRACTICE', $this->tool( ExitCode::OK, 'import', '--practice' ) );
		$this->assertStringStartsWith( 'PRACTICE, DO NOT MERGE: ', $this->on->git( 'log', '-1', '--format=%s', 'woopayments-import' ) );
		$this->assertNotSame( $real, $this->on->git( 'rev-parse', 'woopayments-import' ) );
		$this->assertStringContainsString( 'Problem: This import is for practice. It must not get into core.', $this->tool( ExitCode::FINDINGS, 'verify', 'woopayments-import' ) );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import WooPayments', 'woopayments-import' );
		$output = $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->assertStringContainsString( 'It must not get into core.', $output );
		$this->assertStringContainsString( "The files are the tool's output", $output );
		$this->assertStringContainsString( "For a person: Repair these lines, which are known to be wrong in core:\n  - `includes/class-wc-payments-account.php`: `$line` Core knows better.\n", $output );

		// Without the warning in its message it is the very commit that the real import would end with. It is not ready all the same.
		$this->assertIsString( $real );
		$this->on->git( 'switch', '-q', 'woopayments-import' );
		$bot                   = $this->on->git( 'log', '-1', '--date=raw', '--format=%cd' );
		$developer             = $this->on->environment;
		$this->on->environment = array(
			'GIT_COMMITTER_NAME'  => 'WooPayments import',
			'GIT_COMMITTER_EMAIL' => 'woopayments-import@woocommerce.invalid',
			'GIT_COMMITTER_DATE'  => $bot,
		) + $developer;
		$this->on->git( 'commit', '-q', '--allow-empty', '--amend', '-m', str_replace( 'PRACTICE, DO NOT MERGE: ', '', $this->on->git( 'log', '-1', '--format=%B' ) ) );
		$this->on->environment = $developer;
		$this->assertSame( $real, $this->on->git( 'rev-parse', 'HEAD' ) );
		$this->on->git( 'switch', '-q', '-c', 'again', 'trunk^1' );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import WooPayments', 'woopayments-import' );
		$output = $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->assertStringContainsString( 'Problem: The tool would not make this import for real, whatever its last commit says.', $output );
		$this->assertStringContainsString( trim( $line ), $output );
		$this->assertStringNotContainsString( 'Identical', $output );
	}

	/**
	 * An import like the real one: commits after the base, by several people, with a merged branch in the history. Each later
	 * commit has the message, the people, the times and the files of its own extension commit.
	 */
	public function test_an_import_with_later_commits(): void {
		$extension = $this->on->extension;
		// A branch that was merged before the base, with a file that never was on the main line in that form.
		$this->on->git_in( $extension, 'switch', '-q', '-c', 'side', $this->on->commits['base'] );
		$this->on->commit( $extension, 'On a branch', array( 'includes/class-short-lived.php' => "<?php\n// Never on the main line.\n" ) );
		$this->on->commit(
			$extension,
			'Still there',
			array(
				'includes/class-short-lived.php' => null,
				'client/side.js'                 => "1;\n",
			)
		);
		$this->on->git_in( $extension, 'switch', '-q', 'develop' );
		$this->on->git_in( $extension, 'merge', '-q', '--no-ff', '-m', 'Merge a branch (#8)', 'side' );
		$base  = $this->on->git_in( $extension, 'rev-parse', 'HEAD' );
		$first = $this->on->commit( $extension, "Say more (#9)\n\nSee #3.", array( 'client/index.js' => "// Nine.\n" ) );
		$path  = 'includes/wcpay-functions.php';
		chmod( "$extension/$path", 0755 );
		$tip = $this->on->commit( $extension, 'Change a mode (#10)', array( 'client/index.js' => "// Ten.\n" ) );
		$this->on->set( 'import_base', $base );
		$this->on->set( 'import_tip', $tip );
		$this->name_the_new_class();

		$facts = $this->facts( ExitCode::OK, 'import' );
		$this->assertSame( array( 10, 2 ), array( $facts['commits_in_history'], $facts['commits_after_base'] ) );
		$names = $this->facts( ExitCode::OK, 'rewrite', $base, $first, $tip );
		$pull  = 'https://redirect.github.com/Automattic/woocommerce-payments/pull/';
		foreach (
			array(
				'woopayments-import~2' => array( $first, "Say more ({$pull}9)\n\nSee {$pull}3." ),
				'woopayments-import~1' => array( $tip, "Change a mode ({$pull}10)" ),
			) as $commit => [ $source, $message ]
		) {
			$this->assertSame( "$message\n\nWooPayments-Commit: $source\nWooPayments-Import: commit", $this->on->git( 'log', '-1', '--format=%B', $commit ) );
			$this->assertSame( $this->on->git_in( $extension, 'log', '-1', '--date=raw', '--format=%an <%ae> %ad, %cn <%ce> %cd', $source ), $this->people( $commit ) );
			$this->assertSame( ( (array) $names[ $source ] )['tree'], $this->on->git( 'rev-parse', "$commit^{tree}" ) );
			$this->tool( ExitCode::OK, 'verify', $commit );
		}
		$this->assertNotSame( $this->on->git( 'rev-parse', 'woopayments-import~1^{tree}' ), $this->on->git( 'rev-parse', 'woopayments-import~2^{tree}' ) );
		$this->assertStringStartsWith( '100755 ', $this->on->git( 'ls-tree', 'woopayments-import', 'plugins/woocommerce/includes/woopayments/wcpay-functions.php' ) );
		$this->assertSame( ( (array) $names[ $base ] )['tree'], $this->on->git( 'rev-parse', 'woopayments-import~3^{tree}' ) );
		// The history keeps the branch and its file.
		$this->assertStringContainsString( 'On a branch', $this->on->git( 'log', '--full-history', '--format=%s', 'woopayments-import', '--', '*/class-short-lived.php' ) );
		$this->assertCount( 2, explode( ' ', $this->on->git( 'log', '-1', '--format=%P', 'woopayments-import~4' ) ) );

		// A changed file in any of the parts shows, also when the trailers are right.
		foreach ( array( 'woopayments-import', 'woopayments-import~1', 'woopayments-import~3', 'woopayments-import~4^2' ) as $commit ) {
			$this->on->git( 'switch', '-q', '--detach', $commit );
			$this->change( 'plugins/woocommerce/client/woopayments/client/index.js', "// Slipped in.\n" );
			$this->assertSame( array( 'plugins/woocommerce/client/woopayments/client/index.js' ), $this->with_the_tool( ExitCode::FINDINGS, 'HEAD' )['differences'], $commit );
		}
	}

	/**
	 * With an empty list of removed code the last commit is there and changes nothing.
	 */
	public function test_an_import_that_removes_nothing(): void {
		$layout = 'tools/woopayments-port/config/layout.json';
		$this->on->commit( $this->on->core, 'Remove nothing', array( $layout => (string) json_encode( array( 'removed_from_core' => array() ) + (array) json_decode( $this->content( $layout ), true ) ) ) );
		$facts = $this->facts( ExitCode::OK, 'import' );
		$this->assertSame( array(), $facts['removed'] );
		$this->assertSame( $this->on->git( 'rev-parse', 'woopayments-import~1^{tree}' ), $this->on->git( 'rev-parse', 'woopayments-import^{tree}' ) );
		$this->assertStringContainsString( 'layout.json. Files: 0.', $this->on->git( 'log', '-1', '--format=%B', 'woopayments-import' ) );
		$this->tool( ExitCode::OK, 'verify', 'woopayments-import' );
	}

	/**
	 * A place in core that is not settled stops the import and the check of its merge. A practice import goes on.
	 */
	public function test_open_places_stop_the_import(): void {
		$file = 'tools/woopayments-port/config/layout.json';
		$open = array(
			'what'       => 'tests/unit/',
			'state'      => 'Decided, not done.',
			'settled_by' => 'A round of work.',
		);
		$this->on->commit( $this->on->core, 'Leave a place open', array( $file => (string) json_encode( array( 'open' => array( $open ) ) + (array) json_decode( $this->content( $file ), true ) ) ) );
		foreach ( array( array( ExitCode::STOPPED, 'import' ), array( ExitCode::FINDINGS, 'import', '--dry-run' ), array( ExitCode::OK, 'doctor' ) ) as $call ) {
			$this->assertStringContainsString( "These places in core are not settled. Files keep the place that the import gives them, so settle each one first, and then take its row out of \"open\" in config/layout.json:\n  tests/unit/\n    Decided, not done.\n    Settled by: A round of work.\n", (string) preg_replace( '/^ {9}/m', '', $this->tool( ...$call ) ) );
		}
		$this->tool( ExitCode::OK, 'import', '--practice' );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import', 'woopayments-import' );
		$this->assertStringContainsString( 'These places in core are not settled.', $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' ) );
	}

	/**
	 * A line of product code that is marked as wrong in core stops the import, in any list. The same mark on a test does not,
	 * and nor does a line that people repair in core, but the text for the pull request names both.
	 */
	public function test_lines_that_are_wrong_in_core(): void {
		$list       = 'tools/woopayments-port/config/exceptions.json';
		$exceptions = json_decode( $this->content( $list ), true );
		$this->assertIsArray( $exceptions );
		$mark = function ( string $file, string $line, ?string $in_core, string $kind = 'paths' ) use ( $exceptions, $list ): void {
			$row = array(
				'file'   => $file,
				'line'   => $line,
				'reason' => 'A line.',
			);

			$exceptions[ $kind ] = array( $row + array_filter( array( 'in_core' => $in_core ) ) );
			$this->on->commit( $this->on->core, 'Mark a line', array( $list => (string) json_encode( $exceptions ) ) );
		};
		$file = 'includes/class-wc-payments-account.php';
		$test = 'tests/unit/test-class-wc-payments-account.php';
		foreach ( array( 'paths', 'plain_texts' ) as $kind ) {
			$mark( $file, "return 'US';", 'wrong', $kind );
			$this->assertStringContainsString( "wrong in core. Change them in the extension:\n  $file: return 'US';\n    A line.\n", $this->tool( ExitCode::STOPPED, 'import' ) );
		}
		foreach ( array( array( $file, "return 'US';", null ), array( $file, "return 'XX';", 'wrong' ), array( $test, '<?php', 'wrong' ), array( $test, '<?php', 'repair', 'text_domains' ), array( $test, '<?php', 'repair', 'test_code' ), array( $file, "return 'US';", 'repair' ) ) as $row ) {
			$mark( ...$row );
			$text = $this->tool( ExitCode::OK, 'import', '--dry-run', '--markdown' );
			$this->assertSame( null !== $row[2] && "return 'XX';" !== $row[1], str_contains( $text, "- Repair these lines, which are known to be wrong in core:\n  - `$row[0]`: `$row[1]` A line.\n" ) );
		}
	}

	/**
	 * The import wants the reviewed parser too.
	 */
	public function test_another_parser_stops_the_import(): void {
		$lock = 'tools/woopayments-port/composer.lock';
		$this->on->commit( $this->on->core, 'Another parser', array( $lock => (string) preg_replace( '/("name": "nikic\/php-parser",\s*"version": ")[^"]+/', '${1}v0.0.1', $this->content( $lock ) ) ) );
		$this->assertStringContainsString( 'The PHP parser is not the one in composer.lock', $this->tool( ExitCode::STOPPED, 'import' ) );
	}

	/**
	 * Only merged commits can be imported, in the order of the extension's main branch.
	 */
	public function test_the_import_takes_only_merged_commits(): void {
		$words = 'must both be commits of the extension\'s main branch';
		$this->on->git_in( $this->on->extension, 'switch', '-q', '-c', 'side', $this->on->commits['base'] );
		$side = $this->on->commit( $this->on->extension, 'Not merged', array( 'client/index.js' => "2;\n" ) );
		$this->on->git_in( $this->on->extension, 'switch', '-q', 'develop' );
		$this->on->git_in( $this->on->extension, 'merge', '-q', '--no-ff', '-m', 'Later', 'side' );
		$newest = $this->on->git_in( $this->on->extension, 'rev-parse', 'HEAD' );
		$this->on->git_in( $this->on->clone, 'fetch', '-q', 'origin' );
		foreach ( array( array( $this->on->commits['base'], $side ), array( $side, $side ), array( $side, $newest ), array( $this->on->commits['account'], $this->on->commits['base'] ) ) as [ $base, $tip ] ) {
			$this->on->set( 'import_base', $base );
			$this->on->set( 'import_tip', $tip );
			$this->assertStringContainsString( $words, $this->tool( ExitCode::STOPPED, 'import' ) );
		}
		$this->on->set( 'import_base', $this->on->commits['base'] );
		$this->assertStringNotContainsString( $words, $this->tool( ExitCode::OK, 'import', '--dry-run' ) );
	}

	/**
	 * The import and `doctor` stop when the extension lacks a change it needs first, or when the patch that asks for it is
	 * gone, and go on once the extension has it.
	 */
	public function test_prerequisites(): void {
		$path  = 'includes/wcpay-functions.php';
		$tip   = $this->on->commit( $this->on->extension, 'Get ready', array( $path => str_replace( "<?php\n", "<?php\n// Ready for core.\n", (string) file_get_contents( "{$this->on->extension}/$path" ) ) ) );
		$patch = $this->on->git_in( $this->on->extension, 'diff', 'HEAD^', 'HEAD' ) . "\n";
		$file  = 'prerequisites/01-ready.patch';
		$this->on->set( 'prerequisites', array( $file ) );
		$words = 'does not have these changes yet at the import tip';
		$calls = array( array( ExitCode::FINDINGS, 'import', '--dry-run' ), array( ExitCode::STOPPED, 'import' ), array( ExitCode::OK, 'doctor' ) );
		foreach ( $calls as $call ) {
			$this->assertStringContainsString( "$file (the file is gone, so this cannot be checked)\n", $this->tool( ...$call ) );
		}
		$this->on->commit( $this->on->core, 'Ask for a change', array( "tools/woopayments-port/$file" => $patch ) );
		foreach ( $calls as $call ) {
			$output = $this->tool( ...$call );
			$this->assertStringContainsString( $words, $output );
			$this->assertStringContainsString( "$file\n", $output );
		}
		$this->on->set( 'import_tip', $tip );
		// The classes of the later pull requests have no row, so only that is left.
		foreach ( array( array( ExitCode::OK, 'doctor' ), array( ExitCode::STOPPED, 'import', '--dry-run' ) ) as $call ) {
			$output = $this->tool( ...$call );
			$this->assertStringNotContainsString( $words, $output );
			$this->assertStringContainsString( 'these classes have no row in the name table: WC_Payments_Fee_Service.', $output );
			$this->assertStringContainsString( '"WC_Payments_Fee_Service": { "name": "FeeService"', $output );
		}
		$this->name_the_new_class();
		$this->tool( ExitCode::OK, 'doctor' );
	}

	/**
	 * Something that the extension must remove first is still there: the import and `doctor` stop and name it, with what removes
	 * it. An import for practice goes on, and `verify` says the same about its merge.
	 */
	public function test_what_must_be_gone_is_still_there(): void {
		$this->must_be_gone( 'return \'US\';' );
		$words = 'These must be gone from the extension at the import tip ' . $this->on->commits['base'] . ":\n  includes/class-wc-payments-account.php: return 'US';\n    Core has its own.\nMerge the change that does this";
		foreach ( array( array( ExitCode::FINDINGS, 'import', '--dry-run' ), array( ExitCode::STOPPED, 'import' ), array( ExitCode::OK, 'doctor' ) ) as $call ) {
			$this->assertStringContainsString( $words, (string) preg_replace( '/^ {9}/m', '', $this->tool( ...$call ) ) );
		}
		$this->assertSame( '', $this->on->git( 'branch', '--list', 'woopayments-import' ) );
		$this->tool( ExitCode::OK, 'import', '--practice' );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import WooPayments', 'woopayments-import' );
		$this->assertStringContainsString( $words, $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' ) );
		$this->must_be_gone( '', 'package.json', '' );
		$this->assertStringContainsString( "\n  package.json\n    Core has its own.\n", $this->tool( ExitCode::STOPPED, 'import', '--branch', 'other' ) );
	}

	/**
	 * Once the import tip is a commit without it, nothing stops the import.
	 */
	public function test_what_must_be_gone_is_gone(): void {
		$this->on->set( 'import_tip', $this->on->commit( $this->on->extension, 'Remove a file', array( 'package.json' => null ) ) );
		$this->name_the_new_class();
		foreach ( array( array( 'return \'US\';' ), array( '', 'package.json' ) ) as $row ) {
			$this->must_be_gone( ...$row );
			$this->tool( ExitCode::OK, 'import', '--dry-run' );
			$this->tool( ExitCode::OK, 'doctor' );
		}
		$this->tool( ExitCode::OK, 'import' );
	}

	/**
	 * A row that never found anything, because of a wrong text or a file that git does not have, is no proof that it is gone.
	 */
	public function test_what_must_be_gone_was_never_there(): void {
		$this->on->set( 'import_tip', $this->on->commits['account'] );
		foreach ( array( array( 'return \'USA\';', 'includes/class-wc-payments-account.php' ), array( '', 'vendor/engine/engine.php' ) ) as $row ) {
			$this->must_be_gone( ...$row );
			foreach ( array( array( ExitCode::FINDINGS, 'import', '--dry-run' ), array( ExitCode::STOPPED, 'import' ), array( ExitCode::OK, 'doctor' ) ) as $call ) {
				$this->assertStringContainsString( 'so the row checks nothing', $this->tool( ...$call ) );
			}
		}
	}

	/**
	 * A change that the extension must have first is known by a text that it adds. The import stops while the text is missing,
	 * and also when the import base has it already, because the row then proves nothing.
	 */
	public function test_what_must_be_there(): void {
		$file  = 'includes/class-wc-payments-account.php';
		$row   = fn( string $text ) => $this->on->set(
			'must_be_there',
			array(
				array(
					'file'   => $file,
					'text'   => $text,
					'reason' => 'Core needs it.',
				),
			)
		);
		$row( "return 'CA';" );
		$words = "These must be in the extension at the import tip {$this->on->commits['base']}:\n  $file: return 'CA';\n    Core needs it.\n";
		foreach ( array( array( ExitCode::FINDINGS, 'import', '--dry-run' ), array( ExitCode::STOPPED, 'import' ), array( ExitCode::OK, 'doctor' ) ) as $call ) {
			$this->assertStringContainsString( $words, (string) preg_replace( '/^ {9}/m', '', $this->tool( ...$call ) ) );
		}
		$this->tool( ExitCode::OK, 'import', '--practice' );
		$this->on->set( 'import_tip', $this->on->commits['account'] );
		$this->tool( ExitCode::OK, 'import', '--dry-run' );
		// The same code with other spaces is the same code.
		$row( "return   'CA' ;" );
		$this->tool( ExitCode::OK, 'import', '--dry-run' );
		$row( 'class WC_Payments_Account' );
		$this->assertStringContainsString( 'The import base has this already, so the row checks nothing.', $this->tool( ExitCode::FINDINGS, 'import', '--dry-run' ) );
	}

	/**
	 * A comment or a text that says the same as the code is not the code.
	 */
	public function test_what_must_be_there_must_be_code(): void {
		$file = 'includes/class-wc-payments-account.php';
		$code = (string) file_get_contents( "{$this->on->extension}/$file" );
		foreach ( array( "// Later: ready_for_core();\n", "/* ready_for_core(); */\n", "\$later = 'ready_for_core();';\n" ) as $line ) {
			$this->on->git_in( $this->on->extension, 'switch', '-q', 'develop' );
			$tip = $this->on->commit( $this->on->extension, 'Say it', array( $file => "$code\n$line" ) );
			$this->on->set( 'import_tip', $tip );
			$this->on->set(
				'must_be_there',
				array(
					array(
						'file'   => $file,
						'text'   => 'ready_for_core();',
						'reason' => 'Core needs it.',
					),
				)
			);
			$this->assertStringContainsString( "These must be in the extension at the import tip $tip:\n  $file: ready_for_core();", $this->tool( ExitCode::STOPPED, 'import' ) );
		}
	}

	/**
	 * A slip of the pen in what only the import reads stops every command, so none of its checks can be turned off that way.
	 */
	public function test_slips_in_the_import_settings(): void {
		$folder = 'tools/woopayments-port/config';
		$files  = array(
			'layout.json'    => array(
				array( '"open": []', '"opened": []', '"open" is missing.' ),
				array( '"open": []', '"open": false', '"open" must be a list.' ),
				array( '"open": []', '"open": [ { "what": "assets/", "state": "Later.", "setled_by": "A row." } ]', '"open" row 1 "setled_by": there is no such key here.' ),
			),
			'extension.json' => array(
				array( '"must_be_gone":[]', '"must_be_gone":""', '"must_be_gone" must be a list.' ),
				array( '"must_be_there":[]', '"must_be_there":[{"file":"a.php","text":"","reason":"Why."}]', '"must_be_there" row 1 "text" is "", and must be text.' ),
				array( '"import_tip":"', '"import_tip":"abc', 'and must be a full commit or tree id.' ),
			),
		);
		foreach ( $files as $file => $slips ) {
			$good = $this->content( "$folder/$file" );
			foreach ( $slips as [ $right, $wrong, $message ] ) {
				$this->assertStringContainsString( $right, $good );
				$this->on->commit( $this->on->core, 'Mistype it', array( "$folder/$file" => str_replace( $right, $wrong, $good ) ) );
				$this->assertStringContainsString( $message, $this->tool( ExitCode::STOPPED, 'import', '--dry-run' ) );
			}
			$this->on->commit( $this->on->core, 'Correct it', array( "$folder/$file" => $good ) );
		}
	}

	/**
	 * A name that nobody has approved stops the real import, and not one for practice. The message has the first ten and their
	 * number. The row says `true` or nothing.
	 */
	public function test_names_that_nobody_approved(): void {
		$table = 'tools/woopayments-port/data/name-table.json';
		$good  = $this->content( $table );
		$with  = static fn( string $says ): string => (string) preg_replace( '/("WC_Payments_Account": \{.*?), "approved": true \}/', "\$1$says }", $good );
		$this->on->commit( $this->on->core, 'Propose a name', array( $table => $with( '' ) ) );
		foreach ( array( array( ExitCode::FINDINGS, 'import', '--dry-run' ), array( ExitCode::STOPPED, 'import' ), array( ExitCode::OK, 'doctor' ) ) as $call ) {
			$this->assertStringContainsString( "Names that wait for approval: 1. Read each one, change it if needed, and write `\"approved\": true` into its row in data/name-table*.json. They are WC_Payments_Account.\n", $this->tool( ...$call ) );
		}
		$this->tool( ExitCode::OK, 'import', '--practice' );
		foreach ( array( 'false', 'null', '"yes"', '1' ) as $says ) {
			$this->on->commit( $this->on->core, 'Mistype it', array( $table => $with( ", \"approved\": $says" ) ) );
			foreach ( array( array( ExitCode::STOPPED, 'import', '--branch', 'other' ), array( ExitCode::FINDINGS, 'doctor' ) ) as $call ) {
				$this->assertStringContainsString( "\"approved\" is $says, and must be true.", $this->tool( ...$call ) );
			}
		}
		$rows = array();
		foreach ( range( 11, 22 ) as $number ) {
			$rows[ "WC_Payments_New_$number" ] = array(
				'name' => "New$number",
				'file' => "includes/class-wc-payments-new-$number.php",
				'how'  => 'rules',
			);
		}
		$this->on->commit(
			$this->on->core,
			'Approve it, and propose twelve',
			array(
				$table => $good,
				'tools/woopayments-port/data/name-table-more.json' => NameTable::file( TinyExtension::ROOT, '', $rows ),
			)
		);
		$this->assertMatchesRegularExpression( '/Names that wait for approval: 12\. .* They are WC_Payments_New_11, (?:WC_Payments_New_1\d, ){8}WC_Payments_New_20 and 2 more\.\n/', $this->tool( ExitCode::STOPPED, 'import', '--branch', 'other' ) );
		$this->on->commit( $this->on->core, 'Take them back', array( 'tools/woopayments-port/data/name-table-more.json' => null ) );
		$this->tool( ExitCode::OK, 'import', '--dry-run' );
	}

	/**
	 * The steps in the README that take the import's code out leave a tool that works: PHPStan and the unit tests pass without
	 * that code, and so do a port and its check.
	 */
	public function test_the_import_code_can_go(): void {
		$copy = Folders::make() . '/tool';
		$this->on->process( array( 'cp', '-R', TinyExtension::PACKAGE, $copy ) );
		// In core's workspace the package has such a folder already, and its links lead nowhere from the copy.
		$this->on->process( array( 'rm', '-rf', "$copy/node_modules" ) );
		symlink( Scenario::node_modules(), "$copy/node_modules" );
		$this->on->process( array( 'rm', '-r', "$copy/src/Import", "$copy/tests/EndToEnd/ImportTest.php", "$copy/tests/fixtures/output/import.txt", "$copy/prerequisites" ) );
		$files = array();
		foreach ( Folders::read( "$copy/src" ) as $path => $code ) {
			$files[ $path ] = (string) preg_replace( array( '~^.*// Import only\.\n~m', '~^use \S+\\\\Import\\\\\w+;\n~m' ), '', $code );
		}
		Folders::write( "$copy/src", $files );
		$test = (string) file_get_contents( "$copy/tests/Unit/ToolTest.php" );
		$test = (string) preg_replace( array( '~^use \S+\\\\HistoryStream;\n~m', '~\t/\*\*(?:\n\t \*.*)+\n\tpublic function test_history_stream.*?\n\t}\n\n~s' ), '', $test );
		Folders::write( "$copy/tests/Unit", array( 'ToolTest.php' => $test ) );
		$this->on->start_with_the_code();
		foreach ( array(
			'layout'    => array( 'open', 'about_open' ),
			'extension' => array( 'import_base', 'prerequisites', 'must_be_there', 'must_be_gone' ),
		) as $name => $gone ) {
			foreach ( array( $copy, "{$this->on->core}/tools/woopayments-port" ) as $folder ) {
				$settings = (array) json_decode( (string) file_get_contents( "$folder/config/$name.json" ), true );
				Folders::write( "$folder/config", array( "$name.json" => (string) json_encode( array_diff_key( $settings, array_flip( $gone ) ) ) ) );
			}
		}
		foreach ( array( array( 'phpstan', 'analyse', '--no-progress', '--memory-limit=2G' ), array( 'phpunit', '--testsuite', 'unit' ) ) as $check ) {
			[ $status, $output ] = $this->on->process( array( 'sh', '-c', 'cd "$0" && "$@"', $copy, PHP_BINARY, 'vendor/bin/' . array_shift( $check ), ...$check ) );
			$this->assertSame( 0, $status, $output );
		}

		$tool = "{$this->on->core}/tools/woopayments-port";
		$this->on->process( array( 'rm', '-r', "$tool/src", "$tool/vendor" ) );
		symlink( "$copy/vendor", "$tool/vendor" );
		Folders::write( "$tool/src", $files );
		$this->on->git( 'add', '-A' );
		$this->on->git( 'commit', '-q', '-m', 'Take the import out' );
		$this->on->git( 'switch', '-q', '-c', 'work' );
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->tool( ExitCode::OK, 'list' );
		$this->tool( ExitCode::OK, 'verify', 'HEAD' );
		$this->tool( ExitCode::OK, 'doctor' );
		$this->tool( ExitCode::USAGE, 'import' );
	}

	/**
	 * The merge that GitHub makes for the pull request is not the merge of the import, and neither is the one that brings a
	 * long-lived branch into trunk later. `verify` names the merge of the import, and nothing more.
	 */
	public function test_the_merges_around_the_import(): void {
		$this->on->git( 'switch', '-q', '-c', 'long-lived' );
		$this->on->set( 'pull_request_branches_in_core', array( 'trunk', 'long-lived' ) );
		$this->on->git( 'switch', '-q', '-c', 'pull-request' );
		$this->assertStringContainsString( ' They are now: trunk, long-lived.', $this->tool( ExitCode::OK, 'import' ) );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import WooPayments', 'woopayments-import' );
		$import = $this->on->git( 'rev-parse', 'HEAD' );
		$this->on->commit( $this->on->core, 'Repair a line', array( 'plugins/woocommerce/a.txt' => "a\n" ) );
		$this->on->git( 'switch', '-q', 'long-lived' );
		$this->on->git( 'merge', '-q', '--no-ff', '-m', 'Merge pull request #1', 'pull-request' );
		$short = fn( string $name ): string => substr( $this->on->git( 'rev-parse', $name ), 0, 12 );
		$says  = fn(): string => "Stopped: {$short( 'HEAD' )} merges a branch, and the import came in with it. Check the merge of the import itself: tools/woopayments-port/bin/woopayments-port verify {$short( $import )}\n";
		$this->assertSame( $says(), $this->tool( ExitCode::STOPPED, 'verify', 'HEAD' ) );
		$this->tool( ExitCode::OK, 'verify', $short( $import ) );

		$this->on->commit( $this->on->core, 'Work on the branch', array( 'plugins/woocommerce/d.txt' => "d\n" ) );
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->on->git( 'merge', '-q', '--no-ff', '-m', 'Merge the long-lived branch', 'long-lived' );
		$this->assertSame( $says(), $this->tool( ExitCode::STOPPED, 'verify', 'HEAD' ) );

		// Any other merge after the import gets the answer for merges, also when its branch merged trunk.
		$this->on->git( 'switch', '-q', '-c', 'next' );
		$this->on->commit( $this->on->core, 'Something else', array( 'plugins/woocommerce/b.txt' => "b\n" ) );
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->on->commit( $this->on->core, 'Meanwhile', array( 'plugins/woocommerce/c.txt' => "c\n" ) );
		$this->on->git( 'switch', '-q', 'next' );
		$this->on->git( 'merge', '-q', '--no-ff', '-m', 'Merge trunk', 'trunk' );
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->on->git( 'merge', '-q', '--no-ff', '-m', 'Merge pull request #2', 'next' );
		$this->assertStringContainsString( ' has 2 parents, and a port has one', $this->tool( ExitCode::STOPPED, 'verify', 'HEAD' ) );
	}

	/**
	 * A tool that changed after the import makes another one. `verify` says so, names the files, and points to the tool as it was,
	 * which still finds the import in order. Where only the history differs, it says that.
	 */
	public function test_the_merge_of_the_import_after_an_update_of_the_tool(): void {
		$this->tool( ExitCode::OK, 'import' );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import WooPayments', 'woopayments-import' );
		$merge    = $this->on->git( 'rev-parse', 'HEAD' );
		$template = 'tools/woopayments-port/templates/OldNames.php.template';
		$good     = $this->content( $template );
		$this->on->commit( $this->on->core, 'Update the tool', array( $template => "$good// Newer.\n" ) );
		$output = $this->tool( ExitCode::FINDINGS, 'verify', $merge );
		$this->assertStringContainsString( "\nFiles that differ: 1\n  plugins/woocommerce/src/Internal/WooPayments/Legacy/OldNames.php\n", $output );
		$this->assertStringContainsString( 'also when the version is the same', $output );
		$this->assertStringNotContainsString( "tool's output", $output );
		$this->assertSame( 1, preg_match( '/: (git -C .* diff [0-9a-f]{12} [0-9a-f]{12})\n/', $output, $command ) );
		$this->assertStringContainsString( "\n-// Newer.\n", $this->on->process( array( 'sh', '-c', $command[1] ?? '' ) )[1] );
		$this->assertSame( array( 'plugins/woocommerce/src/Internal/WooPayments/Legacy/OldNames.php' ), $this->facts( ExitCode::FINDINGS, 'verify', $merge )['other_files'] );
		$this->on->git( 'switch', '-q', '--detach', $merge );
		$this->tool( ExitCode::OK, 'verify', 'HEAD' );

		$this->on->git( 'switch', '-q', 'woopayments-import' );
		$this->on->git( 'commit', '-q', '--amend', '-m', "Another message\n\nWooPayments-Import: removals {$this->on->commits['base']}" );
		$this->on->git( 'switch', '-q', '-c', 'again', "$merge^1" );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import WooPayments', 'woopayments-import' );
		$output = $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->assertStringContainsString( ', made by no tool that it names. ', $output );
		$this->assertStringContainsString( 'No file differs at the end of the two.', $output );
	}

	/**
	 * What was converted once is used again until something changes that decides the result. What `composer install` writes with
	 * each new commit of core does not decide it; the code of the tool does.
	 */
	public function test_the_stored_results(): void {
		$tool = "{$this->on->core}/tools/woopayments-port";
		unlink( "$tool/vendor" );
		mkdir( "$tool/vendor" );
		foreach ( (array) glob( TinyExtension::PACKAGE . '/vendor/*' ) as $entry ) {
			$name = basename( (string) $entry );
			'composer' === $name ? Folders::write( "$tool/vendor/composer", Folders::read( (string) $entry ) ) : symlink( (string) realpath( (string) $entry ), "$tool/vendor/$name" );
		}
		$stores = function (): int {
			$this->tool( ExitCode::OK, 'import', '--dry-run' );
			return count( (array) glob( dirname( $this->on->core ) . '/workshops/*/converted/*' ) );
		};
		$this->assertSame( 1, $stores() );
		$installed = "$tool/vendor/composer/installed.php";
		$this->assertNotFalse( file_put_contents( $installed, preg_replace( "/'reference' => [^,]+,/", "'reference' => '" . str_repeat( 'a', 40 ) . "',", (string) file_get_contents( $installed ), 1, $count ) ) );
		$this->assertSame( 1, $count );
		$this->assertSame( 1, $stores() );
		$rule = 'tools/woopayments-port/src/Rewrite/Rules/TextDomains.php';
		$this->on->commit( $this->on->core, 'Change a rule', array( $rule => $this->content( $rule ) . "// Changed.\n" ) );
		$this->assertSame( 2, $stores() );
	}

	/**
	 * An import for practice has another last commit, because its message says what it is. The text for its pull request names
	 * that commit, also when it is asked for later.
	 */
	public function test_the_text_for_a_practice_import(): void {
		$this->tool( ExitCode::OK, 'import', '--practice' );
		$last = $this->on->git( 'rev-parse', 'woopayments-import' );
		$text = $this->tool( ExitCode::OK, 'import', '--dry-run', '--practice', '--markdown' );
		$this->assertStringContainsString( "import --dry-run --practice`. The last commit must be `$last`.", $text );
		$this->assertStringContainsString( 'it must say that the files are the tool\'s output but that the commit is not in order, and end with exit code 1.', $text );
		$this->assertStringNotContainsString( 'identical to the tool', $text );
		$real = $this->tool( ExitCode::OK, 'import', '--dry-run', '--markdown' );
		$this->assertStringNotContainsString( $last, $real );
		$this->assertStringContainsString( 'It must say that the commit is identical to the tool\'s output.', $real );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import', 'woopayments-import' );
		$this->assertStringContainsString( "The files are the tool's output, but this commit is not in order", $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' ) );
	}

	/**
	 * The lines that the import prints for `git blame` do what they promise: a renamed line belongs to who wrote it.
	 */
	public function test_blame(): void {
		$output = $this->tool( ExitCode::OK, 'import' );
		$rules  = $this->on->git( 'rev-parse', 'woopayments-import~1' );
		preg_match( '/^# WooPayments: the commit .*\n[0-9a-f]{40}\n/m', $output, $found );
		$lines = $found[0] ?? '';
		$this->assertStringContainsString( "\n$rules\n", $lines );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import', 'woopayments-import' );
		$this->on->commit( $this->on->core, 'Skip the renaming commit', array( '.git-blame-ignore-revs' => $lines ) );
		$who = fn( string ...$options ): string => (string) preg_replace( '/^.*\((.*?)\s+\d{4}-.*$/s', '$1', $this->on->git( ...array( 'blame', ...array_values( $options ), '-L', '/^class Account/,+1', self::ACCOUNT ) ) );
		$this->assertSame( 'WooPayments import', $who() );
		$this->assertSame( 'Ext Author', $who( '--ignore-revs-file', '.git-blame-ignore-revs' ) );
	}

	/**
	 * Asks for something to be gone at the import tip.
	 *
	 * @param string $text The text.
	 * @param string $file The extension file that has it.
	 * @param string $by   What removes it.
	 */
	private function must_be_gone( string $text, string $file = 'includes/class-wc-payments-account.php', string $by = 'pull request 3' ): void {
		$this->on->set(
			'must_be_gone',
			array(
				array(
					'file'   => $file,
					'text'   => $text,
					'reason' => 'Core has its own.',
				),
			)
		);
	}

	/**
	 * The import stops when it would have to guess whether a number in a message is a pull request.
	 */
	public function test_the_import_does_not_guess_numbers(): void {
		$this->on->set( 'import_tip', $this->on->commits['account'] );
		foreach ( array(
			2 => 3,
			1 => '2, 3',
			0 => '1, 2, 3',
		) as $highest => $guessed ) {
			$this->on->commit( $this->on->core, 'Use an old list', array( 'tools/woopayments-port/data/pull-numbers.json' => "{\"source\":\"Made up.\",\"read\":\"never\",\"highest\":$highest,\"count\":0,\"pulls\":[]}" ) );
			$this->assertStringContainsString( "Commit messages name $guessed, which data/pull-numbers.json does not cover", $this->tool( ExitCode::FINDINGS, 'import', '--dry-run' ) );
			$this->tool( ExitCode::STOPPED, 'import' );
		}
	}

	/**
	 * A merge in the extension's history keeps both parents, and a file that only merges have: one adds it, the next removes it.
	 */
	public function test_a_merge_in_the_history(): void {
		$git = fn( string ...$words ): string => $this->on->git_in( $this->on->extension, ...$words );
		$git( 'switch', '-q', '-c', 'side', $this->on->commits['base'] );
		$this->on->commit( $this->on->extension, 'On the side', array( 'includes/side.php' => "<?php\n" ) );
		$git( 'switch', '-q', '-C', 'develop', $this->on->commits['base'] );
		$this->on->commit( $this->on->extension, 'On the main branch', array( 'includes/main.php' => "<?php\n" ) );
		$git( 'merge', '-q', '--no-ff', '--no-commit', 'side' );
		$merge = $this->on->commit( $this->on->extension, 'Merge the side', array( 'includes/only-here.php' => "<?php\n" ) );
		$git( 'switch', '-q', '-c', 'side-2' );
		$this->on->commit( $this->on->extension, 'On the side again', array( 'includes/side-2.php' => "<?php\n" ) );
		$git( 'switch', '-q', 'develop' );
		$git( 'merge', '-q', '--no-ff', '--no-commit', 'side-2' );
		$base = $this->on->commit( $this->on->extension, 'Merge and clean up', array( 'includes/only-here.php' => null ) );
		$this->on->set( 'import_base', $base );
		$this->on->set( 'import_tip', $base );
		$this->tool( ExitCode::OK, 'import' );
		$copy = 'woopayments-import~3';
		$this->assertStringContainsString( "WooPayments-Commit: $merge", $this->on->git( 'log', '-1', '--format=%B', $copy ) );
		$this->assertCount( 2, explode( ' ', $this->on->git( 'log', '-1', '--format=%P', $copy ) ) );
		$this->assertStringContainsString( 'only-here.php', $this->on->git( 'ls-tree', '-r', '--name-only', $copy ) );
		foreach ( array( $copy, "$copy^1", "$copy^2" ) as $commit ) {
			$this->tool( ExitCode::OK, 'verify', $commit );
		}

		// After the base, a merge is one commit with all that it brings.
		$git( 'switch', '-q', '-c', 'later', $base );
		$this->on->commit( $this->on->extension, 'One', array( 'includes/later-1.php' => "<?php\n" ) );
		$this->on->commit( $this->on->extension, 'Two', array( 'includes/later-2.php' => "<?php\n" ) );
		$git( 'switch', '-q', 'develop' );
		$git( 'merge', '-q', '--no-ff', '-m', 'Merge the later ones', 'later' );
		$this->on->git_in( $this->on->clone, 'fetch', '-q', 'origin' );
		$this->on->set( 'import_tip', $git( 'rev-parse', 'HEAD' ) );
		$facts = $this->facts( ExitCode::OK, 'import', '--dry-run' );
		$this->assertSame( 1, $facts['commits_after_base'] );
		$this->assertContains( 'plugins/woocommerce/includes/woopayments/later-1.php', (array) $facts['files_added_to_core'] );
	}

	/**
	 * A class that only the import base has needs a reviewed name too, because the rules run there.
	 */
	public function test_a_class_that_only_the_base_has(): void {
		$file = 'includes/class-wc-payments-short-lived.php';
		$this->on->set( 'import_base', $this->on->commit( $this->on->extension, 'Add a class', array( $file => "<?php\n/**\n * Short.\n */\n\nclass WC_Payments_Short_Lived {\n}\n" ) ) );
		$this->on->set( 'import_tip', $this->on->commit( $this->on->extension, 'Remove it', array( $file => null ) ) );
		$this->name_the_new_class();
		$output = $this->tool( ExitCode::STOPPED, 'import' );
		$this->assertStringContainsString( '"WC_Payments_Short_Lived": { "name": "ShortLived"', $output );
		$this->assertStringContainsString( '`doctor` names the rows that the import tip needs, in seconds.', $output );
	}

	/**
	 * Two files of the history that would share one place in core stop the import.
	 */
	public function test_two_files_of_the_history_with_one_place(): void {
		$old = 'plugins/woocommerce/includes/woopayments/class-old.php';
		$this->tool( ExitCode::OK, 'import', '--dry-run' );
		// The first commit has includes/class-old.php. This gives a class of the base the same place.
		$file = 'tools/woopayments-port/config/layout.json';
		$json = (string) file_get_contents( "{$this->on->core}/$file" );
		$this->on->commit( $this->on->core, 'Move a folder', array( $file => str_replace( '"moves": [', '"moves": [ { "from": "client/index.js", "to": "' . $old . '" },', $json ) ) );
		$this->assertStringContainsString( "Two files of the history, client/index.js and includes/class-old.php, would both go to $old.", $this->tool( ExitCode::STOPPED, 'import', '--dry-run' ) );
	}

	/**
	 * A dry run and a refused import leave the checkout as it was. The import refuses a checkout with changes, and an existing
	 * branch.
	 */
	public function test_the_import_is_careful(): void {
		$before = Folders::read( $this->on->core );
		$this->tool( ExitCode::OK, 'import', '--dry-run' );
		$this->assertSame( $before, Folders::read( $this->on->core ) );

		file_put_contents( "{$this->on->core}/plugins/woocommerce/woocommerce.php", "<?php\n// Changed.\n" );
		$this->assertStringContainsString( 'uncommitted changes', $this->tool( ExitCode::STOPPED, 'import' ) );
		$this->on->git( 'checkout', '-q', '.' );
		$this->tool( ExitCode::OK, 'import' );
		$this->assertStringContainsString( 'already exists', $this->tool( ExitCode::STOPPED, 'import' ) );
	}

	/**
	 * The facts of an import, and what it prints.
	 */
	public function test_the_report(): void {
		$this->on->commit(
			$this->on->extension,
			'Break a path',
			array(
				'client/a.scss'  => "a { background: url( '../assets/b.svg' ); }\n",
				'client/b.js'    => "one( 'woocommerce-payments' );\ntwo( \"woocommerce-payments\" );\nthree( 'woocommerce-payments/a' );\n",
				'assets/b.svg'   => '<svg/>',
				'includes/c.php' => "<?php\n/**\n * @new-tag WC_Payments_Account\n */\n",
			)
		);
		$tip = $this->on->git_in( $this->on->extension, 'rev-parse', 'HEAD' );
		$this->on->set( 'import_tip', $tip );
		$this->name_the_new_class();
		$dry    = $this->facts( ExitCode::OK, 'import', '--dry-run', '--branch', 'mine' );
		$facts  = $this->facts( ExitCode::OK, 'import', '--branch', 'mine' );
		$parent = fn( string $name ): string => $this->on->git( 'rev-parse', $name );
		$this->assertSame( array( 'dry run', 'imported' ), array( $dry['result'], $facts['result'] ) );
		$this->assertSame( array_diff_key( $dry, array( 'result' => 1 ) ), array_diff_key( $facts, array( 'result' => 1 ) ) );
		$this->assertSame( array( $this->on->commits['base'], $tip, 'mine', '' ), array( $facts['base'], $facts['tip'], $facts['branch'], $facts['problems'] ) );
		$this->assertSame( array( $parent( 'mine' ), $parent( 'mine~1' ), $parent( 'mine~7' ), $parent( 'mine~8' ), $parent( 'mine^{tree}' ) ), array( $facts['last_commit'], $facts['line'], $facts['rules'], $facts['history'], $facts['tree'] ) );
		$this->assertSame( explode( "\n", $this->on->git( 'ls-tree', '-r', '--name-only', 'mine' ) ), $facts['files_added_to_core'] );
		$this->assertSame( array( 'leads to assets/b.svg in the extension', 'no rule reads this doc tag, and it holds old class names: WC_Payments_Account' ), array_column( (array) $facts['broken'], 'why' ) );
		$this->assertSame( 1, $facts['old_names_in_tags'] );
		$this->assertSame( 2, ( (array) $facts['slugs'] )['plugins/woocommerce/client/woopayments/client/b.js'] ?? 0 );
		$this->assertStringStartsWith( 'woopayments-port ', is_string( $facts['tool'] ) ? $facts['tool'] : '' );
		$output = $this->tool( ExitCode::OK, 'import' );
		$count  = count( (array) $facts['files_added_to_core'] );
		foreach (
			array(
				"Import of the extension up to $tip, $count files in core.\n",
				"  history   2 commits up to {$this->on->commits['base']}, files at",
				"  rules     {$parent( 'mine~7' )} applies",
				"  commits   6 rewritten commits after that\n",
				"  removals  {$parent( 'mine' )} removes 1 files",
				"\n  doc tags  1 lines have a doc tag that no rule reads, with an old class name\n",
				"  includes/c.php line 3: * @new-tag WC_Payments_Account\n",
				"\n    leads to assets/b.svg in the extension",
				'Lines that still say `woocommerce-payments`, ' . array_sum( array_filter( (array) $facts['slugs'], 'is_int' ) ) . ' in ' . count( (array) $facts['slugs'] ) . ' files.',
				"\n  plugins/woocommerce/client/woopayments/client/b.js: 2\n",
				"  git merge --no-ff --allow-unrelated-histories 'woopayments-import'\nThen check that merge: tools/woopayments-port/bin/woopayments-port verify HEAD\n",
			) as $part
		) {
			$this->assertStringContainsString( $part, $output );
		}
		$this->assertStringNotContainsString( 'PRACTICE', $output );
		$text = $this->tool( ExitCode::OK, 'import', '--dry-run', '--markdown' );
		foreach (
			array(
				"up to commit `$tip`, with its history: $count files.",
				"- History: 2 commits up to `{$this->on->commits['base']}`",
				"- Rules: `{$parent( 'mine~7' )}`",
				'- After that: 6 extension commits',
				"- Removals: `{$parent( 'mine' )}` removes 1 files",
				'leads to assets/b.svg in the extension',
				"The last commit must be `{$parent( 'mine' )}`.",
			) as $part
		) {
			$this->assertStringContainsString( $part, $text );
		}
		$this->assertStringNotContainsString( 'This import is not ready', $text );
	}

	/**
	 * What people read, word for word, as in OutputTest.
	 */
	public function test_the_output(): void {
		$this->on->set( 'import_tip', $this->on->commits['conflict'] );
		$this->type( ExitCode::OK, 'doctor' );
		$this->type( ExitCode::STOPPED, 'import', '--dry-run' );
		$this->on->set( 'import_tip', $this->on->commits['account'] );
		$this->on->set( 'prerequisites', array( 'prerequisites/01.patch' ) );
		$this->type( ExitCode::STOPPED, 'import' );
		$this->type( ExitCode::FINDINGS, 'import', '--dry-run' );
		$this->on->set( 'prerequisites', array() );
		$this->type( ExitCode::OK, 'import', '--dry-run' );
		$this->type( ExitCode::OK, 'import', '--dry-run', '--markdown' );
		$this->type( ExitCode::OK, 'import' );
		$this->type( ExitCode::STOPPED, 'import' );
		$this->type( ExitCode::OK, 'verify', 'woopayments-import' );
		$this->type( ExitCode::OK, 'verify', 'woopayments-import~1' );
		$this->type( ExitCode::OK, 'verify', 'woopayments-import~2' );
		$this->type( ExitCode::OK, 'verify', 'woopayments-import~3' );
		$this->on->git( 'merge', '-q', '--no-ff', '--allow-unrelated-histories', '-m', 'Import WooPayments', 'woopayments-import' );
		$this->type( ExitCode::OK, 'verify', 'HEAD' );
		$this->compare( 'import' );
	}

	/**
	 * The text for the pull request names what people must still do, and how to merge.
	 */
	public function test_the_text_for_the_pull_request(): void {
		$text = $this->tool( ExitCode::OK, 'import', '--dry-run', '--markdown' );
		$this->assertStringNotContainsString( 'Repair these lines', $text );
		$readme = (string) file_get_contents( TinyExtension::PACKAGE . '/README.md' );
		foreach ( ImportCommand::BESIDES as $item ) {
			foreach ( array( $text, $this->tool( ExitCode::OK, 'import', '--dry-run' ), $readme ) as $place ) {
				$this->assertStringContainsString( "\n- $item\n", $place );
				$this->assertStringContainsString( "\n\n" . ImportCommand::MEASURED . "\n", $place );
			}
		}
		$list = 'tools/woopayments-port/config/exceptions.json';
		$all  = (array) json_decode( $this->content( $list ), true );
		$file = 'tests/unit/test-class-wc-payments-account.php';
		$rows = array(
			array(
				'file'    => $file,
				'line'    => '<?php',
				'reason'  => 'A test.',
				'in_core' => 'wrong',
			),
		);
		$this->on->commit( $this->on->core, 'Mark a line', array( $list => (string) json_encode( array( 'paths' => $rows ) + $all ) ) );
		$text = $this->tool( ExitCode::OK, 'import', '--dry-run', '--markdown' );
		foreach ( array( "wrong in core:\n  - `$file`: `<?php` A test.\n", 'with a merge commit, never squashed or rebased', 'verify HEAD' ) as $part ) {
			$this->assertStringContainsString( $part, $text );
		}
		$rows = array(
			'missing_names' => array(
				array(
					'file'   => 'includes/a.php',
					'line'   => 'a();',
					'reason' => 'For now.',
				),
			),
		) + $all;
		$this->on->commit( $this->on->core, 'Accept a line', array( $list => (string) json_encode( $rows ) ) );
		$this->on->set( 'prerequisites', array( 'prerequisites/none.patch' ) );
		$text = $this->tool( ExitCode::FINDINGS, 'import', '--dry-run', '--markdown' );
		$this->assertStringContainsString( "a person accepted that:\n  - `includes/a.php`: `a();` For now.\n", $text );
		$this->assertStringContainsString( '**This import is not ready', $text );
		$this->assertStringContainsString( 'none.patch', is_string( $this->facts( ExitCode::FINDINGS, 'import', '--dry-run' )['problems'] ) ? (string) $this->tool( ExitCode::FINDINGS, 'import', '--dry-run' ) : '' );
	}

	/**
	 * Adds the row for the class of pull request 4 to the name table.
	 */
	private function name_the_new_class(): void {
		$rows = array(
			'WC_Payments_Fee_Service' => array(
				'name' => 'FeeService',
				'file' => 'includes/class-wc-payments-fee-service.php',
				'how'  => 'rules',
			),
		);
		$this->on->commit( $this->on->core, 'Name the new class', array( 'tools/woopayments-port/data/name-table-pr-4.json' => str_replace( '"rules" }', '"rules", "approved": true }', NameTable::file( TinyExtension::ROOT, '', $rows ) ) ) );
	}

	/**
	 * Checks a commit that does not have the tool in it, from the branch that has the tool.
	 *
	 * @param int    $status The expected exit code.
	 * @param string $commit The commit.
	 * @return array<mixed> The facts.
	 */
	private function with_the_tool( int $status, string $commit ): array {
		$commit = $this->on->git( 'rev-parse', $commit );
		$this->on->git( 'switch', '-q', 'trunk' );
		return $this->facts( $status, 'verify', $commit );
	}
}
