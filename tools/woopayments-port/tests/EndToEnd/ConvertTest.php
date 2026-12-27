<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\ExitCode;

/**
 * What a port brings besides converted code, and what it leaves out: names, the changelog entry, the version of templates, and
 * the notes for a person. The rules themselves have their own tests.
 */
final class ConvertTest extends ScenarioTestCase {

	/**
	 * Runs a port and gives what Convert says.
	 *
	 * @param string ...$arguments The arguments of `port`.
	 * @return array<mixed>
	 */
	private function converted( string ...$arguments ): array {
		return $this->stage( $this->facts( ExitCode::OK, 'port', ...$arguments ), 'Convert' );
	}

	/**
	 * The notes for a person, as one text.
	 *
	 * @param array<mixed> $convert What Convert says.
	 */
	private function notes( array $convert ): string {
		return implode( "\n", array_filter( (array) $convert['for_a_person'], 'is_string' ) );
	}

	/**
	 * Changes that touch no code core carries make no commit. The result says what was left out, and `list` agrees.
	 */
	public function test_nothing_to_port(): void {
		$before = $this->on->git( 'for-each-ref' );
		$output = $this->tool( ExitCode::OK, 'port', '6' );
		$this->assertStringEndsWith( "2 Convert  ok    nothing to port: this change does not touch any code that core carries\n   Not ported, dependency manifests; decide whether core needs the same change: package.json\n", $output );
		$this->assertSame( array( 'files the built-in has removed; decide whether it needs an equivalent change' => array( 'includes/retired/class-wc-payments-retired.php' ) ), $this->converted( '5' )['not_ported'] );
		$this->assertSame( $before, $this->on->git( 'for-each-ref' ) );
		$list = $this->facts( ExitCode::OK, 'list' );
		$this->assertArrayNotHasKey( $this->on->commits['plumbing'], (array) $list['not_ported'] );
		$this->assertArrayNotHasKey( $this->on->commits['removed-only'], (array) $list['not_ported'] );
	}

	/**
	 * The rules can leave nothing of a change. `list` cannot see that, so the port prints the command that records it. It never
	 * lists a branch that is not merged, so there is nothing to record for one.
	 */
	public function test_a_change_that_the_rules_undo(): void {
		$main  = 'woocommerce-payments.php';
		$files = array( $main => file_get_contents( "{$this->on->extension}/$main" ) . "include_once __DIR__ . '/includes/class-wc-payments-account.php';\n" );
		$this->branch_in_the_extension( 'develop', $files );
		$output = $this->tool( ExitCode::OK, 'port', 'origin/fix/thing' );
		$this->assertStringContainsString( 'nothing to port: the converted files are the same', $output );
		$this->assertStringNotContainsString( '--allow-empty', $output );
		$commit = $this->merge_in_the_extension( 8, $files );
		$output = $this->tool( ExitCode::OK, 'port', '8' );
		$this->assertStringContainsString( 'nothing to port: the converted files are the same before and after this change', $output );
		$this->assertSame( 1, preg_match( '/is dealt with: git (commit .*)$/m', $output, $found ) );
		$this->on->process( array( 'sh', '-c', "cd '{$this->on->core}' && git " . ( $found[1] ?? '' ) ) );
		$this->assertArrayNotHasKey( $commit, (array) $this->facts( ExitCode::OK, 'list' )['not_ported'] );
	}

	/**
	 * A new class gets a proposed name, in a table file of its own that is part of the commit. So does a new test class.
	 */
	public function test_a_new_class(): void {
		$root = 'Automattic\\WooCommerce\\';
		$from = 'by the rules; review it like code, it cannot change later';
		$this->assertSame(
			array(
				'WC_Payments_Fee_Service' => array(
					'name' => "{$root}Internal\\WooPayments\\FeeService",
					'from' => $from,
				),
			),
			$this->converted( '4' )['new_names']
		);
		$rows = $this->on->git( 'show', 'HEAD:tools/woopayments-port/data/name-table-pr-4.json' );
		$this->assertStringContainsString( '"WC_Payments_Fee_Service": { "name": "FeeService"', $rows );
		$this->assertStringContainsString( '"source": "Classes that extension pull request 4 adds."', $rows );
		$this->assertStringContainsString( 'class FeeService', $this->content( 'plugins/woocommerce/src/Internal/WooPayments/FeeService.php' ) );

		$this->merge_in_the_extension( 8, array( 'tests/unit/test-class-wc-payments-fee-service.php' => "<?php\nclass WC_Payments_Fee_Service_Test extends WCPAY_UnitTestCase {\n}\n" ) );
		$this->assertSame(
			array(
				'WC_Payments_Fee_Service_Test' => array(
					'name' => "{$root}Tests\\Internal\\WooPayments\\FeeServiceTest",
					'from' => $from,
				),
			),
			$this->converted( '8' )['new_names']
		);
	}

	/**
	 * A port names only the classes that its own change adds. Two ports made side by side can then be merged, in any order.
	 */
	public function test_two_ports_side_by_side(): void {
		$this->merge_in_the_extension( 8, array( 'includes/class-wc-order-taxes.php' => "<?php\n/**\n * Taxes.\n */\n\nclass WC_Order_Taxes {\n}\n" ) );
		$convert = $this->converted( '8' );
		$this->assertSame( array( 'WC_Order_Taxes' ), array_keys( (array) $convert['new_names'] ) );
		$this->assertStringContainsString( 'this change does not add them: WC_Payments_Fee_Service (includes/class-wc-payments-fee-service.php). They come from an earlier extension change that is not ported.', $this->notes( $convert ) );
		$this->assertStringNotContainsString( 'Fee_Service', $this->content( 'tools/woopayments-port/data/name-table-pr-8.json' ) );

		$this->on->git( 'switch', '-q', '-c', 'other', 'trunk' );
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->on->git( 'merge', '-q', '--no-ff', '-m', 'Merge the other', 'work' );
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->tool( ExitCode::OK, 'verify', 'other~2' );
	}

	/**
	 * A template goes to core's templates. When a port adds or changes one, its version becomes WooCommerce's, however often
	 * that happens, and `verify` finds the same. Other ports leave it alone.
	 */
	public function test_a_template_gets_the_version_of_core(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$source   = 'plugins/woocommerce/includes/class-woocommerce.php';
		$template = 'emails/customer-receipt.php';
		$code     = static fn( string $version, string $word ): string => "<?php\n/**\n * A receipt.\n *\n * @version $version\n */\n\n// See @version 1.0.0.\necho '$word';\n";
		foreach ( array(
			8  => 'one',
			9  => 'two',
			10 => 'three',
		) as $number => $word ) {
			$this->merge_in_the_extension( $number, array( "templates/$template" => $code( '1.0.0', $word ) ) );
			if ( 8 === $number ) {
				$this->assertStringContainsString( "2 Convert  stop  This change touches a template, and its @version must become WooCommerce's version. The tool cannot read that in $source.", $this->tool( ExitCode::STOPPED, 'port', '8' ) );
			}
			$version = '11.' . ( $number - 2 ) . '.0';
			$this->on->commit( $this->on->core, "Start $version", array( $source => "<?php\nclass WooCommerce {\n\tpublic \$version = '$version-dev';\n}\n" ) );
			$this->assertStringContainsString( "The @version of these templates is now $version, WooCommerce's version below this port: plugins/woocommerce/templates/$template.", $this->notes( $this->converted( (string) $number ) ) );
			$this->assertSame( $code( $version, $word ), $this->content( "plugins/woocommerce/templates/$template" ) );
			$this->assertSame( array(), $this->stage( $this->facts( ExitCode::OK, 'verify', 'HEAD' ), 'Compare' )['to_read'] );
		}
		$this->assertStringNotContainsString( '@version', $this->notes( $this->converted( '3' ) ) );
	}

	/**
	 * A line that a change adds and that still has the extension's slug is named, in the port, in its text and by `verify`.
	 * A line that was there before is not, nor is a translation call that the rules changed.
	 */
	public function test_added_lines_with_the_slug(): void {
		$file  = 'includes/wcpay-functions.php';
		$place = 'plugins/woocommerce/includes/woopayments/wcpay-functions.php';
		$code  = (string) file_get_contents( "{$this->on->extension}/$file" );
		$first = "\nas_old( 'woocommerce-payments' );\n";
		$this->merge_in_the_extension( 8, array( $file => $code . $first ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->merge_in_the_extension(
			9,
			array(
				$file             => $code . $first . "__( 'Order', 'woocommerce-payments' );\nas_new( 'woocommerce-payments' );\nas_new( 'woocommerce-payments/a' );\nas_new( \"woocommerce-payments\" );\n",
				'client/group.js' => "// One.\nexport const group = 'woocommerce-payments';\n",
			)
		);
		$convert = $this->converted( '9' );
		$lines   = explode( "\n", $this->content( $place ) );
		$last    = (int) array_search( 'as_new( "woocommerce-payments" );', $lines, true ) + 1;
		$note    = "These added lines still say `woocommerce-payments`. That is right for a slug and wrong for a text domain:\n  plugins/woocommerce/client/woopayments/client/group.js:2\n  $place:" . ( $last - 2 ) . "\n  $place:$last";
		$this->assertContains( $note, (array) $convert['for_a_person'] );
		$this->assertStringContainsString( '   For a person: ' . str_replace( "\n", "\n   ", $note ) . "\n", $this->tool( ExitCode::OK, 'verify', 'HEAD' ) );
		$this->assertStringContainsString( "- $note\n", (string) file_get_contents( "{$this->on->core}/.git/woopayments-port-9.md" ) );
		$this->assertStringNotContainsString( 'still say', $this->tool( ExitCode::OK, 'port', '3' ) );
	}

	/**
	 * Until the release the changelog entry is a comment. After it, the extension's entry is copied. A developer's note in the
	 * extension must not become a public line in core, and several entries are left to a person.
	 */
	public function test_the_changelog_entry(): void {
		$entry = 'plugins/woocommerce/changelog/woopayments-';
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->assertSame( "Significance: patch\nType: dev\nComment: WooPayments (new in this release): Use another country\n", $this->content( "{$entry}3" ) );
		$this->on->set( 'released_in_core', true );
		foreach ( array(
			8  => array( array( 'a' => "Significance: patch\nType: fix\n\nA fix.\n" ), "Significance: patch\nType: fix\n\nA fix.\n", 'The changelog entry is the extension\'s. Check that merchants should see it' ),
			9  => array( array( 'b' => "Significance: patch\nType: dev\n\nTidy up\nthe client.\n" ), "Significance: patch\nType: dev\nComment: Tidy up the client.\n", 'The changelog entry is the extension\'s.' ),
			10 => array( array( 'c' => "Significance: patch\nType: dev\nComment: Nothing.\n" ), "Significance: patch\nType: dev\nComment: Nothing.\n", 'The changelog entry is the extension\'s.' ),
			11 => array( array( 'd' => "Type: fix\n\nOne.\n", 'e' => "Type: fix\n\nTwo.\n" ), null, 'has 2 changelog entries, so none was copied' ), // phpcs:ignore WordPress.Arrays.ArrayDeclarationSpacing.AssociativeArrayFound -- One case on one line.
			12 => array( array( 'd' => null ), null, 'has no changelog entries, so none was copied' ),
		) as $number => [ $files, $expected, $note ] ) {
			$paths = array_map( static fn( string $name ): string => "changelog/$name", array_keys( $files ) );
			$this->merge_in_the_extension( $number, array_combine( $paths, $files ) + array( 'client/index.js' => "// $number\n" ) );
			$this->assertStringContainsString( $note, $this->notes( $this->converted( (string) $number ) ) );
			$this->assertSame( $expected, is_file( "{$this->on->core}/$entry$number" ) ? $this->content( "$entry$number" ) : null );
		}
	}

	/**
	 * Texts that a change adds get core's text domain, in PHP and in scripts, and the port can be checked.
	 */
	public function test_new_texts_get_the_text_domain_of_core(): void {
		$path = 'includes/wcpay-functions.php';
		$code = (string) file_get_contents( "{$this->on->extension}/$path" );
		$this->on->commit(
			$this->on->extension,
			'Add texts (#8)',
			array(
				$path             => "$code\nesc_html_e( 'Pay', 'woocommerce-payments' );\n",
				'client/texts.ts' => "export const pay = __(\n\t'Pay',\n\t'woocommerce-payments'\n);\nexport const slug = 'woocommerce-payments';\n",
			)
		);
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->assertStringContainsString( "\nesc_html_e( 'Pay', 'woocommerce' );\n", $this->content( 'plugins/woocommerce/includes/woopayments/wcpay-functions.php' ) );
		$this->assertSame( "export const pay = __(\n\t'Pay',\n\t'woocommerce'\n);\nexport const slug = 'woocommerce-payments';\n", $this->content( 'plugins/woocommerce/client/woopayments/client/texts.ts' ) );
		$this->tool( ExitCode::OK, 'verify', 'HEAD' );
	}

	/**
	 * The mode of a file comes along: a script that can run, and a link, which is never read as code.
	 */
	public function test_file_modes(): void {
		$path = 'includes/wcpay-functions.php';
		chmod( "{$this->on->extension}/$path", 0755 );
		symlink( 'wcpay-functions.php', "{$this->on->extension}/includes/link.php" );
		$this->merge_in_the_extension( 8, array( $path => file_get_contents( "{$this->on->extension}/$path" ) . "new \\WC_Payments_Account();\n" ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		$folder = 'plugins/woocommerce/includes/woopayments';
		$this->assertStringStartsWith( '100755 ', $this->on->git( 'ls-tree', 'HEAD', "$folder/wcpay-functions.php" ) );
		$this->assertStringStartsWith( '120000 ', $this->on->git( 'ls-tree', 'HEAD', "$folder/link.php" ) );
		$this->assertSame( 'wcpay-functions.php', $this->on->git( 'show', "HEAD:$folder/link.php" ) );
	}

	/**
	 * A change that makes carried code use a class that core does not carry stops, with the place.
	 */
	public function test_a_port_cannot_bring_in_a_missing_name(): void {
		$path = 'includes/wcpay-functions.php';
		$this->merge_in_the_extension( 8, array( $path => file_get_contents( "{$this->on->extension}/$path" ) . "\nnew \\WC_Payments_Retired();\n" ) );
		$head = $this->on->git( 'rev-parse', 'HEAD' );
		foreach ( array( array( '8' ), array( '8', '--dry-run' ) ) as $arguments ) {
			$output = $this->tool( ExitCode::STOPPED, 'port', ...$arguments );
			$this->assertStringContainsString( "\n2 Convert  stop  ", $output );
			$this->assertStringContainsString( "$path line 17: new \\WC_Payments_Retired();\n     This uses the class WC_Payments_Retired,", $output );
			$this->assertStringContainsString( '"missing_names" in config/exceptions.json', $output );
		}
		$this->assertSame( array( $head, '' ), array( $this->on->git( 'rev-parse', 'HEAD' ), $this->on->git( 'status', '--porcelain' ) ) );
	}

	/**
	 * What a port breaks outside PHP is on the list for a person. A problem that the file had before is not.
	 */
	public function test_broken_places(): void {
		$line   = static fn( string $name ): string => "import '../assets/images/$name.svg';\n";
		$this->merge_in_the_extension(
			8,
			array(
				'client/a.js'         => $line( 'b' ),
				'assets/images/b.svg' => '<svg/>',
				'assets/images/c.svg' => '<svg>c</svg>',
			)
		);
		$output = $this->tool( ExitCode::OK, 'port', '8' );
		$this->assertStringContainsString( '   The tool does not correct these places.', $output );
		$this->assertStringContainsString( "client/a.js line 1: import '../assets/images/b.svg';", $output );
		$this->assertStringContainsString( 'The tool does not correct these places.', (string) file_get_contents( "{$this->on->core}/.git/woopayments-port-8.md" ) );
		$this->merge_in_the_extension( 9, array( 'client/a.js' => $line( 'b' ) . $line( 'c' ) ) );
		$this->assertSame( array( 'leads to assets/images/c.svg in the extension' ), array_column( (array) $this->converted( '9' )['broken'], 'why' ) );
	}

	/**
	 * What becomes of a changed image, font or stylesheet. Each goes where WooCommerce keeps its own, a stylesheet that core's build
	 * makes itself is no work for anybody, and a new file without a place needs a person.
	 */
	public function test_assets(): void {
		$css = "a { background: url( '../images/b.svg' ); }\n";
		$this->merge_in_the_extension(
			8,
			array(
				'assets/images/b.svg'      => '<svg/>',
				'assets/fonts/b.woff'      => 'A font.',
				'assets/css/admin.css'     => $css,
				'assets/css/admin.rtl.css' => $css,
			)
		);
		$output = $this->tool( ExitCode::OK, 'port', '8', '--dry-run' );
		$this->assertStringContainsString( "Not ported, files that core's build makes itself; nothing to do: assets/css/admin.rtl.css\n", $output );
		$convert = $this->converted( '8' );
		$this->assertSame( array( 'files that core\'s build makes itself; nothing to do' => array( 'assets/css/admin.rtl.css' ) ), $convert['not_ported'] );
		$this->assertStringNotContainsString( 'no place of their own', $this->notes( $convert ) );
		$this->assertSame(
			"plugins/woocommerce/assets/fonts/b.woff\nplugins/woocommerce/assets/images/woopayments/b.svg\nplugins/woocommerce/changelog/woopayments-8\nplugins/woocommerce/client/legacy/css/woopayments-admin.scss",
			$this->on->git( 'show', '--format=', '--name-only', 'HEAD' )
		);
		$this->assertSame( "a { background: url( '../images/woopayments/b.svg' ); }\n", $this->content( 'plugins/woocommerce/client/legacy/css/woopayments-admin.scss' ) );

		// The second name is the one that WordPress asks for.
		$this->merge_in_the_extension(
			9,
			array(
				'assets/css/admin.rtl.css' => null,
				'assets/css/admin-rtl.css' => "$css/* More. */\n",
			)
		);
		$this->assertStringContainsString( 'nothing to port: this change does not touch any code that core carries', $this->tool( ExitCode::OK, 'port', '9' ) );

		// The autoloader decides where a class goes, so it needs no row.
		$this->merge_in_the_extension( 10, array( 'lib/thing.php' => "<?php\nnamespace WCPay\\Vendor;\nclass Thing {}\n" ) );
		$this->tool( ExitCode::OK, 'port', '10' );

		$this->merge_in_the_extension( 11, array( 'assets/css/new.css' => $css ) );
		$this->assertStringContainsString( 'These files have no place in core: assets/css/new.css. Decide where WooCommerce keeps such a file.', $this->tool( ExitCode::STOPPED, 'port', '11' ) );
	}

	/**
	 * The extension's main file. Core does not get it, so a person sees what changed there: below its header the start in core
	 * may need the same, and in the header the tool takes three values over. `list` waits for both.
	 */
	public function test_the_main_file(): void {
		$main   = 'woocommerce-payments.php';
		$code   = (string) file_get_contents( "{$this->on->extension}/$main" );
		$header = 'plugins/woocommerce/src/Internal/WooPayments/Legacy/ExtensionHeader.php';
		$fence  = static fn( string $lines ): string => ":\n\n````diff\n$lines\n````\n";

		// Only the header.
		$code = str_replace( array( 'Version: 11.3.1', 'up to: 11.3.0' ), array( 'Version: 11.4.0', 'up to: 11.4.0' ), $code );
		$this->merge_in_the_extension( 8, array( $main => $code ) );
		$this->assertStringContainsString( '#8', $this->tool( ExitCode::OK, 'list' ) );
		$convert = $this->converted( '8' );
		$this->assertSame( array(), $convert['not_ported'] );
		$this->assertStringContainsString( "Only the header of the extension's main file ($main) changed, and core does not get that file. The tool has written the values that the code reads into Legacy\\ExtensionHeader. Check whether another line of the header matters for WooCommerce" . $fence( "- * WC tested up to: 11.3.0\n+ * WC tested up to: 11.4.0\n- * Version: 11.3.1\n+ * Version: 11.4.0" ), $this->notes( $convert ) );
		$this->assertStringContainsString( "		'WCRequires' => '7.6',\n		'RequiresWP' => '6.0',\n		'Version'    => '11.4.0',\n", $this->content( $header ) );
		$this->assertStringContainsString( "- Only the header of the extension's main file", (string) file_get_contents( trim( $this->on->git( 'rev-parse', '--path-format=absolute', '--git-path', 'woopayments-port-8.md' ) ) ) );

		// Only the code below it: nothing to port, and still something to do.
		$more = implode( '', array_map( static fn( int $number ): string => "// $number\n", range( 1, 41 ) ) );
		$this->merge_in_the_extension( 9, array( $main => $code . $more ) );
		$output = $this->tool( ExitCode::OK, 'port', '9' );
		$this->assertStringContainsString( 'nothing to port: the converted files are the same before and after this change', $output );
		$this->assertStringContainsString( "The extension's main file ($main) changed, and core does not get that file. In core, people write the code that starts the built-in. Decide whether that code needs the same change:\n", $output );
		$this->assertStringContainsString( "+// 40\n", $output );
		$this->assertMatchesRegularExpression( '/not ported  [0-9a-f]{12} Change \(9\) \(#9\)\n/', $this->tool( ExitCode::OK, 'list' ), 'A change to nothing else is not lost.' );
		$this->assertStringNotContainsString( '+// 41', $output );
		$this->assertMatchesRegularExpression( "~and 1 more lines: git diff [0-9a-f]{12} [0-9a-f]{12} -- $main\n~", $output );
		$this->assertStringContainsString( 'To record that it is dealt with', $output );
	}

	/**
	 * The note for a person about a class without a name that an earlier change brought. A script needs none.
	 */
	public function test_the_notes(): void {
		$this->merge_in_the_extension( 10, array( 'client/index.js' => "// 10\n" ) );
		$notes = $this->notes( $this->converted( '10' ) );
		$this->assertStringStartsWith( 'These classes have no name yet, and this change does not add them: WC_Payments_Fee_Service', $notes );
		$this->assertStringNotContainsString( "\n", $notes );
	}

	/**
	 * Every kind of change is in the result, with where it comes from, and so is what is left out.
	 */
	public function test_the_files(): void {
		$this->merge_in_the_extension( 8, array( 'client/gone.js' => "gone\n" ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->merge_in_the_extension(
			9,
			array(
				'client/gone.js'  => null,
				'client/more.js'  => "1;\n",
				'client/index.js' => "// Changed.\n",
				'package.json'    => "{ \"a\": 1 }\n",
				'.gitignore'      => "x\n",
			)
		);
		$convert = $this->converted( '9' );
		$folder  = 'plugins/woocommerce/client/woopayments/client';
		$this->assertSame(
			array( 'added plugins/woocommerce/changelog/woopayments-9 the-tool', "deleted $folder/gone.js client/gone.js", "changed $folder/index.js client/index.js", "added $folder/more.js client/more.js" ),
			array_map( static fn( $file ): string => implode( ' ', array_map( static fn( $part ): string => is_string( $part ) ? $part : 'the-tool', (array) $file ) ), (array) $convert['files'] )
		);
		$this->assertSame(
			array(
				'repository plumbing that core does not carry' => array( '.gitignore' ),
				'dependency manifests; decide whether core needs the same change' => array( 'package.json' ),
			),
			$convert['not_ported']
		);
	}
}
