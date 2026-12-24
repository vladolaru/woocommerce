<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;

/**
 * What the "Identical" of `verify` stands for on a port. Each test makes a commit that nobody should approve, or changes
 * the tool that does the checking.
 */
final class VerifyTest extends ScenarioTestCase {

	/** The tooling folder in core. */
	private const TOOL = 'tools/woopayments-port';

	/**
	 * A right commit, and one where a person changed a line.
	 */
	public function test_the_files(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$output = $this->tool( ExitCode::OK, 'verify', 'HEAD' );
		$this->assertStringContainsString( "Identical to the tool's output, file by file.", $output );
		$this->assertStringContainsString( 'made from extension commit ' . substr( $this->on->commits['account'], 0, 12 ) . ": Use another country (#3)\n", $output, 'The extension\'s own title shows, whatever the core commit is called.' );
		$this->assertStringNotContainsString( 'Problem', $output );

		$this->change( self::ACCOUNT, str_replace( "return 'CA';", "return 'CA'; // Changed.", $this->content( self::ACCOUNT ) ) );
		$facts = $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->assertSame( array( self::ACCOUNT => "--- a/{$this->account()}\n+++ b/{$this->account()}\n@@ -36 +36 @@ class Account {\n-\t\treturn 'CA';\n+\t\treturn 'CA'; // Changed." ), $facts['differences'] );
		$output = $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->assertStringContainsString( "1 files differ from the tool's output (-), as a person changed them (+):\n\n" . self::ACCOUNT . "\n--- a/", $output );
		$this->assertStringNotContainsString( 'Identical', $output );

		$this->assertStringContainsString( 'Only a commit with exactly one', $this->tool( ExitCode::STOPPED, 'verify', 'trunk' ) );
		$this->on->git( 'switch', '-q', '--detach', 'trunk' );
		$this->on->git( 'merge', '-q', '--no-ff', '-m', $this->on->git( 'log', '-1', '--format=%B', 'woopayments-port/3' ), 'woopayments-port/3' );
		$this->assertStringContainsString( 'and has 2 parents. Only a commit with exactly one', $this->tool( ExitCode::STOPPED, 'verify', 'HEAD' ) );
		$this->assertStringContainsString( 'has no commit nothing', $this->tool( ExitCode::STOPPED, 'verify', 'nothing' ) );
	}

	/**
	 * A file that a person adds, removes, or makes executable is a difference too.
	 */
	public function test_other_changes_than_lines(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$good = $this->on->git( 'rev-parse', 'HEAD' );
		chmod( "{$this->on->core}/" . self::ACCOUNT, 0755 );
		$this->on->git( 'commit', '-q', '-a', '--amend', '--no-edit' );
		$this->assertSame( array( self::ACCOUNT => "old mode 100644\nnew mode 100755" ), $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' )['differences'] );
		foreach ( array( 'plugins/woocommerce/new.php', 'plugins/woocommerce/woocommerce.php' ) as $path ) {
			$this->on->git( 'reset', '-q', '--hard', $good );
			$this->change( $path, str_ends_with( $path, 'new.php' ) ? "<?php\n" : null );
			$this->assertSame( array( $path ), array_keys( (array) $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' )['differences'] ) );
		}

		// Each file has its own difference under it. A file that moved is one gone and one new.
		$this->on->git( 'reset', '-q', '--hard', $good );
		$this->on->git( 'mv', self::ACCOUNT, 'plugins/woocommerce/moved.php' );
		$this->on->git( 'commit', '-q', '-a', '--amend', '--no-edit' );
		$differences = (array) $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' )['differences'];
		$this->assertSame( array( 'plugins/woocommerce/moved.php', self::ACCOUNT ), array_keys( $differences ) );
		$this->assertStringStartsWith( '"new file mode 100644\n--- /dev/null\n+++ b/plugins/woocommerce/moved.php\n', (string) json_encode( $differences['plugins/woocommerce/moved.php'], JSON_UNESCAPED_SLASHES ) );
		$this->assertStringNotContainsString( 'moved.php', (string) json_encode( $differences[ self::ACCOUNT ] ) );
	}

	/**
	 * A tool with a local change cannot be used to check anything, or to finish a port. Here someone turns the default of a
	 * payment security filter around, in the commit and in the tool alike.
	 */
	public function test_a_changed_tool_stops(): void {
		$path = 'woocommerce-payments.php';
		$this->on->commit( $this->on->extension, 'Check the origin (#8)', array( $path => file_get_contents( "{$this->on->extension}/$path" ) . "\ndefine( 'WCPAY_CHECK', apply_filters( 'wcpay_enforce_stripe_js_origin', true ) );\n" ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		$core = "plugins/woocommerce/woopayments/$path";
		$this->change( $core, str_replace( 'origin\', true', 'origin\', false', $this->content( $core ) ) );
		$this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );

		$file  = self::TOOL . '/src/Rewrite/Edit.php';
		$good  = $this->content( $file );
		$wrong = str_replace( '$result . substr( $code, $position )', "str_replace( 'origin\', true', 'origin\', false', \$result . substr( \$code, \$position ) )", $good );
		$this->assertNotSame( $good, $wrong );
		Folders::write( $this->on->core, array( $file => $wrong ) );
		foreach ( array( '--no-assume-unchanged', '--assume-unchanged' ) as $hidden ) {
			$this->on->git( 'update-index', $hidden, $file );
			foreach ( array( array( 'verify', 'HEAD' ), array( 'port', '3' ) ) as $command ) {
				$output = $this->tool( ExitCode::STOPPED, ...$command );
				$this->assertStringNotContainsString( 'Identical', $output );
			}
			$this->assertStringContainsString( "  src/Rewrite/Edit.php\n", $this->tool( ExitCode::STOPPED, 'verify', 'HEAD' ) );
		}
		$this->on->git( 'update-index', '--no-assume-unchanged', $file );
		$this->on->git( 'checkout', '-q', $file );
		$this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
	}

	/**
	 * Valid code of the extension that the rules would turn into invalid code is not committed, and nothing says "Identical".
	 */
	public function test_code_that_the_rules_would_break(): void {
		$this->on->commit( $this->on->extension, 'One line (#8)', array( 'includes/class-wc-payments-account.php' => "<?php declare( strict_types=1 ); class WC_Payments_Account {}\n" ) );
		$head = $this->on->git( 'rev-parse', 'HEAD' );
		$this->assertStringContainsString( 'The rules turn includes/class-wc-payments-account.php into code that is not valid PHP', $this->tool( ExitCode::STOPPED, 'port', '8' ) );
		$this->assertSame( array( $head, 'trunk' ), array( $this->on->git( 'rev-parse', 'HEAD' ), $this->on->git( 'rev-parse', '--abbrev-ref', 'HEAD' ) ) );
	}

	/**
	 * The same for files that are new, ignored or gone, wherever they can change what the tool does. Other files may differ.
	 */
	public function test_which_files_of_the_tool_count(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		foreach ( array( 'src/New.php', 'config/.DS_Store', 'templates/x', 'data/name-table-pr-3.json', 'bin/x', 'prerequisites/x' ) as $file ) {
			Folders::write( $this->on->core, array( self::TOOL . "/$file" => '{}' ) );
			$this->assertStringContainsString( "  $file\n", $this->tool( ExitCode::STOPPED, 'verify', 'HEAD' ) );
			unlink( "{$this->on->core}/" . self::TOOL . "/$file" );
		}
		unlink( "{$this->on->core}/" . self::TOOL . '/src/Rewrite/Rules/Rule.php' );
		$this->assertStringContainsString( "  src/Rewrite/Rules/Rule.php\n", $this->tool( ExitCode::STOPPED, 'verify', 'HEAD' ) );
		$this->on->git( 'checkout', '-q', self::TOOL );
		Folders::write( $this->on->core, array( self::TOOL . '/README.md' => 'Notes.' ) );
		$this->tool( ExitCode::OK, 'verify', 'HEAD' );
	}

	/**
	 * Another version of the parser than the one in composer.lock could read the code in another way.
	 */
	public function test_another_parser_stops(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$port = $this->on->git( 'rev-parse', 'HEAD' );
		$lock = self::TOOL . '/composer.lock';
		$this->on->commit( $this->on->core, 'Another parser', array( $lock => (string) preg_replace( '/("name": "nikic\/php-parser",\s*"version": ")[^"]+/', '${1}v0.0.1', $this->content( $lock ) ) ) );
		foreach ( array( array( ExitCode::STOPPED, 'verify', $port ), array( ExitCode::STOPPED, 'port', '4' ), array( ExitCode::FINDINGS, 'doctor' ) ) as $call ) {
			$this->assertStringContainsString( 'The PHP parser is not the one in composer.lock', $this->tool( ...$call ) );
		}
	}

	/**
	 * A commit from a change that is not merged in the extension is a finding, and says where the main branch was read. The
	 * option --unmerged checks only the files. Once the change is merged, the commit is in order.
	 */
	public function test_a_change_that_is_not_merged(): void {
		$extension = $this->on->extension;
		$this->on->git_in( $extension, 'switch', '-q', '-c', 'feature', $this->on->commits['account'] );
		$last = $this->on->commit( $extension, 'A step', array( 'client/new.js' => "1;\n" ) );
		$this->on->git_in( $extension, 'switch', '-q', 'develop' );
		$text = $this->tool( ExitCode::OK, 'port', '--branch-of', $last, '--markdown' );
		$this->assertStringContainsString( 'NOT on the extension\'s main branch', $text );
		$this->assertStringContainsString( 'With `--unmerged` it checks only the files.', $text );

		$output = $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->assertStringContainsString( 'Problem: The extension commit is not merged', $output );
		$this->assertStringContainsString( "The files are the tool's output, but this commit is not in order", $output );
		$this->assertStringNotContainsString( 'Identical', $output );
		$output = $this->tool( ExitCode::OK, 'verify', 'HEAD', '--unmerged' );
		$this->assertStringContainsString( 'NOT on the extension\'s main branch', $output );
		$this->assertStringContainsString( 'Identical', $output );

		// On another machine the commit is not known yet. The tool fetches it, unless it must not.
		$here = $this->on->environment['WOOPAYMENTS_PORT_WORKSHOP'];
		$this->on->environment['WOOPAYMENTS_PORT_WORKSHOP'] = "$here-2";
		$this->tool( ExitCode::OK, 'list' );
		$this->assertStringContainsString( $last, $this->tool( ExitCode::STOPPED, 'verify', 'HEAD', '--unmerged', '--offline' ) );
		$this->tool( ExitCode::OK, 'verify', 'HEAD', '--unmerged' );
		$this->on->environment['WOOPAYMENTS_PORT_WORKSHOP'] = $here;

		$this->on->git_in( $extension, 'merge', '-q', '--no-ff', '-m', 'Merge the feature', 'feature' );
		$this->tool( ExitCode::FINDINGS, 'verify', 'HEAD', '--offline' );
		$output = $this->tool( ExitCode::OK, 'verify', 'HEAD' );
		$head   = substr( $this->on->git_in( $extension, 'rev-parse', 'develop' ), 0, 12 );
		$this->assertStringContainsString( "The extension commit is on the extension's main branch. Read from: develop of $extension, at $head.\n", $output );
		$this->assertStringNotContainsString( 'NOT', $output );
	}

	/**
	 * Read from another address than the configured one, the answer says so.
	 */
	public function test_a_local_clone(): void {
		$this->on->set( 'url', 'https://extension.invalid/' );
		$this->tool( ExitCode::STOPPED, 'port', '3' );
		$this->on->environment['WOOPAYMENTS_PORT_EXTENSION'] = $this->on->extension;
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->assertStringContainsString( '(not the address in config/extension.json)', $this->tool( ExitCode::OK, 'verify', 'HEAD' ) );
	}

	/**
	 * A commit cannot choose which change it is checked against. Here a port of pull request 6, a harmless package bump, says
	 * that its change starts at pull request 7, and so takes back what pull request 7 did.
	 */
	public function test_the_range(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->tool( ExitCode::OK, 'port', '7' );
		$good = $this->on->git( 'rev-parse', 'HEAD' );
		$bump = $this->on->commits['plumbing'];
		$this->on->commit( $this->on->core, "Bump a package\n\nWooPayments-Commit: $bump\nWooPayments-Since: {$this->on->commits['conflict']}\n", array( self::ACCOUNT => $this->on->git( 'show', 'HEAD^:' . self::ACCOUNT ) . "\n" ) );
		$this->assertSame( array( self::ACCOUNT ), array_keys( (array) $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' )['differences'] ), 'The payment change that it takes back shows.' );
		$output = $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->assertStringContainsString( "Checked: the extension's change from {$this->on->commits['removed-only']} to $bump, one commit of its main branch.", $output );
		$this->assertStringContainsString( "Problem: The trailer WooPayments-Since says {$this->on->commits['conflict']}, and a port of this extension commit has no such trailer.", $output );
		$this->assertStringContainsString( 'Problem: The trailer WooPayments-PR says nothing, and a port of this extension commit says https://redirect.github.com/Automattic/woocommerce-payments/pull/6.', $output );
		$this->assertStringNotContainsString( 'Identical', $output );

		// A wrong trailer alone is a finding too: people follow the link in it.
		$message = $this->on->git( 'log', '-1', '--format=%B', $good );
		foreach ( array( "$message\nWooPayments-Since: {$this->on->commits['base']}", str_replace( 'pull/7', 'pull/6', $message ) ) as $wrong ) {
			$this->on->git( 'switch', '-q', '--detach', $good );
			$this->on->git( 'commit', '-q', '--amend', '-m', $wrong );
			$this->assertSame( array(), $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' )['differences'] );
			$this->assertStringContainsString( "The files are the tool's output, but this commit is not in order", $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' ) );
		}
	}

	/**
	 * The only name table file a port may bring is the one the tool writes, with the names of the rules. Any other file, row or
	 * name is a difference.
	 */
	public function test_the_names(): void {
		$data = self::TOOL . '/data';
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->assertSame( array( 'WC_Payments_Fee_Service' => 'FeeService' ), $this->facts( ExitCode::OK, 'verify', 'HEAD' )['new_names'] );
		$this->assertStringContainsString( 'review it like code: WC_Payments_Fee_Service -> FeeService', $this->tool( ExitCode::OK, 'verify', 'HEAD' ) );
		$port  = $this->on->git( 'rev-parse', 'HEAD' );
		$own   = $this->content( "$data/name-table-pr-4.json" );
		$table = $this->content( "$data/name-table.json" );
		$other = str_replace( 'WC_Payments_Fee_Service', 'WC_Payments_Later', str_replace( '"FeeService"', '"Later"', $own ) );
		foreach (
			array(
				'a changed row'              => array( "$data/name-table.json", str_replace( '"name": "Account"', '"name": "Accounts"', $table ) ),
				'a removed row'              => array( "$data/name-table.json", (string) preg_replace( '/^.*"WC_Payments_Account".*\n/m', '', $table ) ),
				'another name'               => array( "$data/name-table-pr-4.json", str_replace( '"FeeService"', '"Fees"', $own ) ),
				'another origin'             => array( "$data/name-table-pr-4.json", str_replace( '"how": "rules"', '"how": "by hand"', $own ) ),
				'a row for a class to come'  => array( "$data/name-table-pr-4.json", str_replace( "\n\t\t\"WC_Payments_Fee", "\n\t\t\"WC_Payments_Later\": { \"name\": \"Later\", \"file\": \"a.php\", \"how\": \"rules\" },\n\t\t\"WC_Payments_Fee", $own ) ),
				'the file of another port'   => array( "$data/name-table-pr-9.json", $other ),
				'a file with any other name' => array( "$data/name-table-extra.json", $other ),
				'a file in a folder below'   => array( "$data/more/name-table-pr-4.json", $other ),
				'a file that is not a table' => array( "$data/other.json", "{}\n" ),
				'a table outside the data'   => array( self::TOOL . '/name-table-pr-4.json', "{}\n" ),
			) as $what => [ $path, $content ]
		) {
			$this->change( $path, $content );
			$this->on->git( 'switch', '-q', '--detach', 'trunk' );
			$this->assertSame( array( $path ), array_keys( (array) $this->facts( ExitCode::FINDINGS, 'verify', 'woopayments-port/4' )['differences'] ), $what );
			$this->on->git( 'switch', '-q', 'woopayments-port/4' );
			$this->on->git( 'reset', '-q', '--hard', $port );
		}
	}

	/**
	 * What the README says about another name for a new class: first the row, in a commit of its own, then the port.
	 */
	public function test_a_name_by_hand(): void {
		$table = self::TOOL . '/data/name-table.json';
		$row   = "\t\t\"WC_Payments_Fee_Service\": { \"name\": \"Fees\", \"file\": \"includes/class-wc-payments-fee-service.php\", \"how\": \"by hand\", \"why\": \"Shorter.\" },\n";
		$this->on->commit( $this->on->core, 'Name a class', array( $table => str_replace( "\"classes\": {\n", "\"classes\": {\n$row", $this->content( $table ) ) ) );
		$facts = $this->facts( ExitCode::OK, 'port', '4' );
		$this->assertSame( array(), $facts['proposed_names'] );
		$this->assertStringContainsString( 'class Fees', $this->content( 'plugins/woocommerce/src/Internal/WooPayments/Fees.php' ) );
		$this->tool( ExitCode::OK, 'verify', 'HEAD' );
	}

	/**
	 * When a commit was made with another tool, a difference can come from that, and the answer says so.
	 */
	public function test_a_commit_of_another_tool(): void {
		$words = 'A difference below can come from the tool, if it is not the same one.';
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->on->set( 'any', 'other thing' );
		$output = $this->tool( ExitCode::OK, 'verify', 'HEAD^' );
		$this->assertStringNotContainsString( $words, $output );
		$this->assertMatchesRegularExpression( '/^Made with: (woopayments-port [\d.]+ \([0-9a-f]{12}\))\. Checked with: (?!\1)woopayments-port [\d.]+ \([0-9a-f]{12}\)\.$/m', $output );
		$this->on->git( 'reset', '-q', '--hard', 'HEAD^' );
		$this->change( self::ACCOUNT, $this->content( self::ACCOUNT ) . "// More.\n" );
		$this->assertStringNotContainsString( $words, $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' ) );
		$this->on->set( 'any', 'thing' );
		$facts = $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD^' );
		$this->assertNotSame( $facts['made_with'], $facts['checked_with'] );
		$this->assertStringContainsString( $words, $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD^' ) );
	}

	/**
	 * Characters that would hide a line in a terminal are spelled out.
	 */
	public function test_hidden_characters(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->change( self::ACCOUNT, $this->content( self::ACCOUNT ) . "pay_me();\x1b[2K\r// Nothing here.\u{202E}\n" );
		$this->assertStringContainsString( '+pay_me();\x1b[2K\x0d// Nothing here.\xe2\x80\xae', $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' ) );
	}

	/**
	 * The path of the account class. It is long, so the expected difference above stays readable.
	 */
	private function account(): string {
		return self::ACCOUNT;
	}
}
