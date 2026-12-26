<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;

/**
 * What `verify` says about a port, and about commits that are not quite one. Whatever a person or git did besides the
 * extension's change must be on the list of files to read, or on the list of names and tables.
 */
final class VerifyTest extends ScenarioTestCase {

	private const NOT_THE_EXTENSIONS = 'not part of the extension\'s change';
	private const MARKS              = 'has conflict marks';
	private const MISSING            = 'the extension\'s change to this file is not in the commit';
	private const DECIDED            = 'a person or git decided';
	private const DIFFERS            = 'differs from both';

	private const CLIENT = 'plugins/woocommerce/client/woopayments/client';
	private const PHP    = 'plugins/woocommerce/src/Internal/WooPayments';
	private const ROWS   = 'tools/woopayments-port/data/name-table-pr-4.json';

	/**
	 * Checks the newest core commit, which has something to read, and gives the files with their reasons.
	 *
	 * @return array<mixed>
	 */
	private function to_read(): array {
		return (array) $this->stage( $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' ), 'Compare' )['to_read'];
	}

	/**
	 * Ports a change that collides, stages what a person makes of it, and finishes with git's command.
	 *
	 * @param int      $number The extension pull request.
	 * @param \Closure $person What the person does.
	 */
	private function resolve( int $number, \Closure $person ): void {
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', (string) $number );
		$person();
		$this->on->git( 'add', '-A' );
		$this->finish();
	}

	/**
	 * A file in core and in the extension, which both change.
	 *
	 * @param string      $path      Its path below the extension's client folder.
	 * @param string      $start     What both start from.
	 * @param string|null $core      What core makes of it, or null when core deletes it.
	 * @param string|null $extension What the extension's pull request 9 makes of it, or null when that deletes it.
	 */
	private function both_change( string $path, string $start, ?string $core, ?string $extension ): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->merge_in_the_extension( 8, array( "client/$path" => $start ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->on->commit( $this->on->core, 'Change it in core', array( self::CLIENT . "/$path" => $core ) );
		$this->merge_in_the_extension( 9, array( "client/$path" => $extension ) );
	}

	/**
	 * The three answers: exactly the extension's file, git's merge with core's own change, and everything else.
	 */
	public function test_the_three_answers(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->on->commit( $this->on->core, 'Add a line in core', array( self::ACCOUNT => $this->content( self::ACCOUNT ) . "// Core's own line.\n" ) );
		$this->tool( ExitCode::OK, 'port', '3' );
		$compare = $this->stage( $this->facts( ExitCode::OK, 'verify', 'HEAD' ), 'Compare' );
		$this->assertSame( array( '2 files: 1 the extension\'s, 1 merged, 0 to read', array( 'plugins/woocommerce/changelog/woopayments-3' ), array( self::ACCOUNT ) ), array( $compare['headline'], $compare['the_extensions'], $compare['merged'] ) );

		$good = $this->content( self::ACCOUNT );
		$this->change( self::ACCOUNT, str_replace( "return 'CA';", "return 'CA'; // Changed.", $good ) );
		$this->assertSame( array( self::ACCOUNT => self::DIFFERS ), $this->to_read() );
		$output = $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->assertStringContainsString( "3 Compare  read  2 files: 1 the extension's, 0 merged, 1 to read\n4 Report\n   Read: " . self::ACCOUNT . " (differs from both)\n", $output );
		$this->assertStringEndsWith( "   Not checked: whether the change works in core, and anything about the tool in this checkout.\n", $output );
		$this->change( self::ACCOUNT, str_replace( "return 'CA';", "return 'US';", $good ) );
		$this->assertSame( array( self::ACCOUNT => self::MISSING ), $this->to_read() );
	}

	/**
	 * The mode of a file counts, and so do files that a person adds, takes out or changes besides the extension's change.
	 */
	public function test_what_a_person_adds(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->change( 'plugins/woocommerce/added.php', "<?php\n" );
		$this->change( 'tools/woopayments-port/src/Line.php', "<?php\n" );
		$this->assertSame(
			array(
				'plugins/woocommerce/added.php'       => self::NOT_THE_EXTENSIONS,
				'tools/woopayments-port/src/Line.php' => self::NOT_THE_EXTENSIONS,
			),
			array_intersect_key( $this->to_read_with_the_tool_of( 'work^' ), array_flip( array( 'plugins/woocommerce/added.php', 'tools/woopayments-port/src/Line.php' ) ) )
		);
		$this->on->git( 'reset', '-q', '--hard', 'HEAD^' );
		$this->tool( ExitCode::OK, 'port', '4' );
		chmod( "{$this->on->core}/" . self::PHP . '/FeeService.php', 0755 );
		$this->on->git( 'commit', '-q', '--amend', '--no-edit', '-a' );
		$this->assertSame( array( self::PHP . '/FeeService.php' => self::DECIDED ), $this->to_read() );
	}

	/**
	 * Checks the commit of the branch `work` with the tool as another commit has it: the commit itself has a broken one.
	 *
	 * @param string $commit The other commit.
	 * @return array<mixed>
	 */
	private function to_read_with_the_tool_of( string $commit ): array {
		$this->on->git( 'switch', '-q', '--detach', $commit );
		$found = (array) $this->stage( $this->facts( ExitCode::FINDINGS, 'verify', 'work' ), 'Compare' )['to_read'];
		$this->on->git( 'switch', '-q', 'work' );
		return $found;
	}

	/**
	 * The extension makes a file executable that core had changed. Git keeps both, and so does the check.
	 */
	public function test_a_mode_in_a_merged_file(): void {
		$path = 'includes/wcpay-functions.php';
		$core = 'plugins/woocommerce/includes/woopayments/wcpay-functions.php';
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->on->commit( $this->on->core, 'Add a line in core', array( $core => $this->content( $core ) . "// Core's own line.\n" ) );
		chmod( "{$this->on->extension}/$path", 0755 );
		$this->merge_in_the_extension( 8, array() );
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->assertStringStartsWith( '100755 ', $this->on->git( 'ls-tree', 'HEAD', $core ) );
		$this->assertSame( array( $core ), $this->stage( $this->facts( ExitCode::OK, 'verify', 'HEAD' ), 'Compare' )['merged'] );
		chmod( "{$this->on->core}/$core", 0644 );
		$this->on->git( 'commit', '-q', '--amend', '--no-edit', '-a' );
		$this->assertSame( array( $core => self::MISSING ), $this->to_read() );
	}

	/**
	 * The names of a port are on the plain list, whoever gave them, and so are its other changes to the tables.
	 */
	public function test_the_names(): void {
		$name = 'Automattic\\WooCommerce\\Internal\\WooPayments\\';
		$this->tool( ExitCode::OK, 'port', '4' );
		$facts = $this->facts( ExitCode::OK, 'verify', 'HEAD' );
		$this->assertSame( array( self::ROWS ), $this->stage( $facts, 'Compare' )['tables'] );
		$this->assertSame( array( "WC_Payments_Fee_Service -> {$name}FeeService" ), $this->stage( $facts, 'Report' )['names'] );

		// A row that slips into the port. Its files are right, and the row shows.
		$row = static fn( string $given, string $file ): array => array(
			'name' => $given,
			'file' => $file,
			'how'  => 'by hand',
			'why'  => 'Slipped in.',
		);
		$fee = $row( 'FeeService', 'includes/class-wc-payments-fee-service.php' );
		$this->change( self::ROWS, NameTable::file( TinyExtension::ROOT, '', array( 'WC_Payments_Fee_Service' => $fee, 'WC_Payments_Later' => $row( 'Sooner', 'includes/later.php' ) ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Two rows.
		$output = $this->tool( ExitCode::OK, 'verify', 'HEAD' );
		$this->assertStringContainsString( "The commit also changes the tool's own tables or settings: " . self::ROWS . "\n", $output );
		$this->assertStringContainsString( "WC_Payments_Later -> {$name}Sooner\n", $output );

		// Another name for the class than its file has.
		$this->change( self::ROWS, NameTable::file( TinyExtension::ROOT, '', array( 'WC_Payments_Fee_Service' => array( 'name' => 'Other' ) + $fee ) ) );
		$this->assertSame( self::NOT_THE_EXTENSIONS, $this->to_read()[ self::PHP . '/FeeService.php' ] );

		// A setting of the tool is not the extension's either.
		$settings = 'tools/woopayments-port/config/extension.json';
		$this->change( self::ROWS, NameTable::file( TinyExtension::ROOT, '', array( 'WC_Payments_Fee_Service' => $fee ) ) );
		$this->change( $settings, $this->content( $settings ) . "\n" );
		$this->assertSame( array( $settings, self::ROWS ), $this->stage( $this->facts( ExitCode::OK, 'verify', 'HEAD' ), 'Compare' )['tables'] );
	}

	/**
	 * A row that is gone: taken out by the port itself, or by an earlier commit, so that the rules named the class again.
	 */
	public function test_a_row_that_is_gone(): void {
		$table = 'tools/woopayments-port/data/name-table.json';
		$rows  = $this->content( $table );
		$less  = (string) preg_replace( '/^.*"WC_Payments_Account":.*\n/m', '', $rows );
		$this->assertNotSame( $rows, $less );
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->change( $table, $less );
		$name = 'Automattic\\WooCommerce\\Internal\\WooPayments\\Account';
		$says = "$name here, by the rules: the name table of this commit has no row for it";
		$this->assertStringContainsString( "Names: WC_Payments_Account -> (no name any more) (was $name); $says", $this->tool( ExitCode::OK, 'verify', 'HEAD' ) );

		$this->on->git( 'reset', '-q', '--hard', 'HEAD^' );
		$this->on->commit( $this->on->core, 'Take a row out', array( $table => $less ) );
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->assertStringContainsString( "Names: WC_Payments_Account -> $says", $this->tool( ExitCode::OK, 'verify', 'HEAD' ) );

		// The port's own rows, taken out of it: the commit then lacks a file of the change.
		$this->on->git( 'reset', '-q', '--hard', 'trunk' );
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->change( self::ROWS, null );
		$this->assertSame( array( self::ROWS => self::MISSING ), $this->to_read() );
	}

	/**
	 * A row that an earlier commit slipped in names a class of the port. The name is on the list all the same.
	 */
	public function test_a_row_from_an_earlier_commit(): void {
		$row = array(
			'name' => 'Slipped',
			'file' => 'includes/class-wc-payments-fee-service.php',
			'how'  => 'by hand',
		);
		$this->on->commit( $this->on->core, 'Name it', array( 'tools/woopayments-port/data/name-table-more.json' => NameTable::file( TinyExtension::ROOT, '', array( 'WC_Payments_Fee_Service' => $row ) ) ) );
		$this->assertStringContainsString( 'Slipped (in the name table before this port, and nobody has approved it there)', $this->tool( ExitCode::OK, 'port', '4' ) );
		$this->assertStringContainsString( 'Names: WC_Payments_Fee_Service -> Automattic\\WooCommerce\\Internal\\WooPayments\\Slipped', $this->tool( ExitCode::OK, 'verify', 'HEAD' ) );
	}

	/**
	 * A conflict that nobody resolved, with git's marks in the file.
	 */
	public function test_conflict_marks(): void {
		$this->edit_the_account_in_core();
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->resolve( 7, static fn() => null );
		$this->assertStringContainsString( '<<<<<<< ', $this->content( self::ACCOUNT ) );
		$this->assertSame( array( self::ACCOUNT => self::MARKS ), $this->to_read() );
	}

	/**
	 * One side deleted the file. Whatever a person keeps, and also what git left there without any marks, is to read.
	 */
	public function test_a_file_that_one_side_deleted(): void {
		$path = self::CLIENT . '/a.js';
		$this->both_change( 'a.js', "a();\n", null, "a();\nb();\n" );
		$this->resolve( 9, static fn() => null );
		$this->assertSame( "a();\nb();\n", $this->content( $path ), 'Git leaves the extension\'s file.' );
		$this->assertSame( array( $path => self::DECIDED ), $this->to_read() );
		$this->on->git( 'reset', '-q', '--hard', 'HEAD^' );
		$this->resolve( 9, fn() => unlink( "{$this->on->core}/$path" ) );
		$this->assertSame( array( $path => self::MISSING ), $this->to_read() );
	}

	/**
	 * The reverse: the extension deleted a file that core changed.
	 */
	public function test_a_file_that_the_extension_deleted(): void {
		$path = self::CLIENT . '/a.js';
		$this->both_change( 'a.js', "a();\n", "a();\ncore();\n", null );
		$this->resolve( 9, static fn() => null );
		$this->assertSame( "a();\ncore();\n", $this->content( $path ), 'Git leaves core\'s file.' );
		$this->assertSame( array( $path => self::MISSING ), $this->to_read() );
		$this->on->git( 'reset', '-q', '--hard', 'HEAD^' );
		$this->resolve( 9, fn() => unlink( "{$this->on->core}/$path" ) );
		$this->assertSame( array( $path => self::DECIDED ), $this->to_read() );
	}

	/**
	 * A picture that both sides changed, where git cannot leave marks. Core's stays, or a person takes the extension's.
	 */
	public function test_a_binary_file(): void {
		$path = self::CLIENT . '/a.png';
		$this->both_change( 'a.png', "\x89PNG\0start", "\x89PNG\0core", "\x89PNG\0extension" );
		$this->resolve( 9, static fn() => null );
		$this->assertSame( array( $path => self::MISSING ), $this->to_read() );
		$this->on->git( 'reset', '-q', '--hard', 'HEAD^' );
		$this->resolve( 9, fn() => Folders::write( $this->on->core, array( $path => "\x89PNG\0extension" ) ) );
		$this->assertSame( array( $path => self::DECIDED ), $this->to_read() );
	}

	/**
	 * Someone moved a file in core. Git follows it there, and `verify` names both places.
	 */
	public function test_a_file_that_core_moved(): void {
		$lines = implode( "\n", range( 1, 30 ) ) . "\n";
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->merge_in_the_extension( 8, array( 'client/a.js' => $lines ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->on->git( 'mv', self::CLIENT . '/a.js', self::CLIENT . '/moved.js' );
		$this->on->git( 'commit', '-q', '-m', 'Move it' );
		$this->merge_in_the_extension( 9, array( 'client/a.js' => "{$lines}31\n" ) );
		$this->tool( ExitCode::OK, 'port', '9' );
		$this->assertSame( "{$lines}31\n", $this->content( self::CLIENT . '/moved.js' ) );
		$this->assertSame(
			array(
				self::CLIENT . '/a.js'     => self::MISSING,
				self::CLIENT . '/moved.js' => self::NOT_THE_EXTENSIONS,
			),
			$this->to_read()
		);
	}

	/**
	 * Core renamed a folder, and the extension adds a class to the old one. Wherever the class ends up, it is to read, or it is
	 * the extension's file at the extension's place.
	 */
	public function test_a_class_for_a_folder_that_core_renamed(): void {
		$class = static fn( string $name ): string => "<?php\n/**\n * One part.\n */\n\nclass WC_Payments_{$name}_Part {\n}\n" . implode( "\n", array_map( static fn( int $number ): string => "// Line $number.", range( 1, 30 ) ) ) . "\n";
		$path  = static fn( string $name ): string => "includes/parts/class-wc-payments-$name-part.php";
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->merge_in_the_extension( 8, array( $path( 'one' ) => $class( 'One' ), $path( 'two' ) => $class( 'Two' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Two files.
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->on->git( 'mv', self::PHP . '/Parts', self::PHP . '/Pieces' );
		$this->on->git( 'commit', '-q', '-m', 'Rename a folder' );
		$this->merge_in_the_extension( 9, array( $path( 'three' ) => $class( 'Three' ) ) );
		$this->resolve( 9, static fn() => null );
		$this->assertSame(
			array(
				self::PHP . '/Parts/ThreePart.php'  => self::MISSING,
				self::PHP . '/Pieces/ThreePart.php' => self::NOT_THE_EXTENSIONS,
			),
			$this->to_read()
		);
	}

	/**
	 * The extension puts a similar class in the place of one that core had changed. Git can take that for a renamed file and
	 * carry core's change into the new class without a word. Both files are to read.
	 */
	public function test_a_class_in_the_place_of_another(): void {
		$class = static fn( string $name ): string => "<?php\n/**\n * Reads.\n */\n\nclass WC_Payments_$name {\n" . implode( '', array_map( static fn( int $number ): string => "\tpublic function part_$number() {\n\t\treturn $number;\n\t}\n", range( 1, 12 ) ) ) . "}\n";
		$path  = static fn( string $name ): string => "includes/class-wc-payments-$name.php";
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->merge_in_the_extension( 8, array( $path( 'returns' ) => $class( 'Returns' ) ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->on->commit( $this->on->core, 'Check who asks', array( self::PHP . '/Returns.php' => str_replace( 'return 6;', "return current_user_can( 'refund' );", $this->content( self::PHP . '/Returns.php' ) ) ) );
		$this->merge_in_the_extension( 9, array( $path( 'returns' ) => null, $path( 'disputes' ) => $class( 'Disputes' ) ) ); // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- Two files.
		$this->tool( ExitCode::OK, 'port', '9' );
		$this->assertStringContainsString( 'current_user_can', $this->content( self::PHP . '/Disputes.php' ), 'Git followed the similar file.' );
		$this->assertSame(
			array(
				self::PHP . '/Disputes.php' => self::DECIDED,
				self::PHP . '/Returns.php'  => self::DECIDED,
			),
			$this->to_read()
		);
	}

	/**
	 * A change that is ported a second time, after someone took it out of core: the files are right, and someone must want that.
	 */
	public function test_a_second_port(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->tool( ExitCode::OK, 'port', '3' );
		$first = $this->on->git( 'rev-parse', 'HEAD' );
		$this->on->git( 'revert', '--no-edit', 'HEAD' );
		$this->tool( ExitCode::OK, 'port', '3', '--force' );
		$this->assertStringContainsString( "Read why this change is ported again; it was in core already, as: $first\n", $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' ) );
		$this->tool( ExitCode::OK, 'verify', $first );
	}

	/**
	 * A squash merge, as GitHub writes it, keeps the trailers in the middle of the message. It is checked like the port itself,
	 * and so is a trailer in other letters.
	 */
	public function test_other_forms_of_the_message(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$message = $this->on->git( 'log', '-1', '--format=%B' );
		foreach ( array( "$message\n\nCo-authored-by: Ext Author <author@example.invalid>", str_replace( 'WooPayments-Commit: ', "woopayments-COMMIT \t:", $message ) ) as $other ) {
			$this->on->git( 'commit', '-q', '--amend', '--cleanup=verbatim', '-m', $other );
			$this->assertSame( $this->on->commits['new-class'], $this->stage( $this->facts( ExitCode::OK, 'verify', 'HEAD' ), 'Read' )['extension_commit'] );
			$this->change( self::PHP . '/FeeService.php', "<?php\n" );
			$this->assertSame( array( self::PHP . '/FeeService.php' => self::DECIDED ), $this->to_read() );
			$this->on->git( 'reset', '-q', '--hard', 'HEAD@{1}' );
		}
	}

	/**
	 * What is not a port: `verify` says in one sentence what it is and what to check instead.
	 */
	public function test_what_is_not_a_port(): void {
		$stops = function ( string $says, string $commit = 'HEAD' ): void {
			$output = $this->tool( ExitCode::STOPPED, 'verify', $commit );
			$this->assertStringContainsString( "\n1 Read     stop  ", $output );
			$this->assertStringContainsString( $says, $output );
		};
		$stops( 'This checkout has no commit nothing.', 'nothing' );
		$stops( 'is not a port: it has no line WooPayments-Commit, so read all of it like any other change.' );
		$this->tool( ExitCode::OK, 'port', '3' );
		$message = $this->on->git( 'log', '-1', '--format=%B' );
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->on->git( 'merge', '-q', '--no-ff', '-m', $message, 'work' );
		$stops( ' has 2 parents, and a port has one; check each commit of the branch that it merges instead: git log ' . $this->on->git( 'rev-parse', 'HEAD^1' ) . '..' . $this->on->git( 'rev-parse', 'HEAD' ) );
		$this->on->git( 'switch', '-q', 'work' );
		$commit = $this->on->commits['account'];
		foreach ( array(
			'names abcdef1 in WooPayments-Commit, and a port names one extension commit in full' => 'WooPayments-Commit: abcdef1',
			"names {$this->on->commits['new-class']} and $commit in WooPayments-Commit" => "WooPayments-Commit: {$this->on->commits['new-class']}\nWooPayments-Commit: $commit",
			'does not have the commit ' . str_repeat( '1', 40 ) . '. Run `git fetch origin` there.' => 'WooPayments-Commit: ' . str_repeat( '1', 40 ),
		) as $says => $trailers ) {
			$this->on->git( 'commit', '-q', '--amend', '-m', "Another\n\n$trailers" );
			$stops( $says );
		}
		$this->on->git( 'switch', '-q', '--orphan', 'alone' );
		$this->on->git( 'commit', '-q', '--allow-empty', '-m', $message );
		$tool = "{$this->on->core}/tools/woopayments-port";
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->assertDirectoryExists( $tool );
		$stops( ' has 0 parents, and a port has one', 'alone' );
	}

	/**
	 * What a person must do about these files is said here too: a reviewer may not have seen the port's own report.
	 */
	public function test_the_notes(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->merge_in_the_extension(
			8,
			array(
				'client/a.scss' => "a { background: url( '../assets/b.svg' ); }\n",
				'assets/b.svg'  => '<svg/>',
			)
		);
		$this->tool( ExitCode::OK, 'port', '8' );
		$output = $this->tool( ExitCode::OK, 'verify', 'HEAD' );
		$this->assertStringContainsString( 'The tool does not correct these places.', $output );
		$this->assertStringContainsString( 'client/a.scss line 1', $output );
	}

	/**
	 * The port of a branch gets the same three answers as any other. That the branch is not merged is said, and changes nothing.
	 */
	public function test_a_branch(): void {
		$account = 'includes/class-wc-payments-account.php';
		$note    = 'The extension commit is not merged into origin/develop of ../woocommerce-payments. Its pull request may still be open. If it was squashed, the change is there as another commit.';
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->merge_in_the_extension( 8, array( 'client/lines.js' => "1;\n2;\n3;\n4;\n5;\n" ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		$output = $this->tool( ExitCode::OK, 'verify', 'HEAD' );
		$this->assertStringNotContainsString( 'not merged', $output );
		$this->assertStringNotContainsString( 'Scripts changed', $output );
		$this->on->commit( $this->on->core, 'Change it in core', array( self::CLIENT . '/lines.js' => "0;\n2;\n3;\n4;\n5;\n" ) );
		$code = (string) file_get_contents( "{$this->on->extension}/$account" );
		$last = $this->branch_in_the_extension( 'develop', array( 'client/lines.js' => "1;\n2;\n3;\n4;\n6;\n" ), array( 'client/new.js' => "1;\n" ) );
		$this->tool( ExitCode::OK, 'port', 'origin/fix/thing' );
		$facts = $this->facts( ExitCode::OK, 'verify', 'HEAD' );
		$this->assertSame( array( $last, false ), array( $this->stage( $facts, 'Read' )['extension_commit'], $this->stage( $facts, 'Read' )['is_merged'] ) );
		$compare = $this->stage( $facts, 'Compare' );
		$this->assertSame( array( array( 'plugins/woocommerce/changelog/woopayments-' . substr( $last, 0, 8 ), self::CLIENT . '/new.js' ), array( self::CLIENT . '/lines.js' ) ), array( $compare['the_extensions'], $compare['merged'] ) );
		$this->assertContains( $note, (array) $this->stage( $facts, 'Report' )['details'] );
		$port = $this->on->git( 'rev-parse', 'HEAD' );

		// One more commit on the branch, which collides.
		$this->edit_the_account_in_core();
		$this->on->git_in( $this->on->extension, 'switch', '-q', 'fix/thing' );
		$this->on->commit( $this->on->extension, 'Step 3', array( $account => str_replace( "return 'FR';", "return 'DE';", $code ) ) );
		$this->on->git_in( $this->on->extension, 'switch', '-q', 'develop' );
		$this->assertStringContainsString( 'Collided: ' . self::ACCOUNT . "\n", $this->tool( ExitCode::NEEDS_A_PERSON, 'port', 'origin/fix/thing' ) );
		Folders::write( $this->on->core, array( self::ACCOUNT => "<?php\n// Resolved.\n" ) );
		$this->on->git( 'add', '-A' );
		$this->finish();
		$this->assertSame( array( self::ACCOUNT => self::DECIDED ), $this->to_read() );
		$this->assertStringContainsString( $note, $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' ) );

		$this->merge_the_branch( '--no-ff' );
		$this->assertStringNotContainsString( 'not merged', $this->tool( ExitCode::OK, 'verify', $port ) );
	}

	/**
	 * Characters that could hide something on the reader's screen are spelled out.
	 */
	public function test_hidden_characters(): void {
		$this->on->commit( $this->on->core, "Port\n\nWooPayments-Commit: \x1b[2Kabc", array( 'plugins/woocommerce/x.txt' => "x\n" ) );
		$this->assertStringContainsString( 'names \x1b[2Kabc in', $this->tool( ExitCode::STOPPED, 'verify', 'HEAD' ) );
	}
}
