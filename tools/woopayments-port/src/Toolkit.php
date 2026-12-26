<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

use Automattic\WooCommerce\WooPaymentsPort\Git\Core;
use Automattic\WooCommerce\WooPaymentsPort\Git\Extension;
use Automattic\WooCommerce\WooPaymentsPort\Messages\PullRequestList;
use Automattic\WooCommerce\WooPaymentsPort\Messages\ReferenceRewriter;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameProposer;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OldNamesFile;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewriter;
use Automattic\WooCommerce\WooPaymentsPort\Scripts\ScriptParser;

/**
 * Builds the parts the commands use from the tooling folder. The tool always works on the core checkout this folder is in.
 */
final class Toolkit {

	/** The tool's name and version, as commits name it. */
	public const VERSION = 'woopayments-port 2.0.0';

	/**
	 * The settings about the extension's repository.
	 *
	 * @var Config
	 */
	public readonly Config $extension;

	/**
	 * The rewriter's settings.
	 *
	 * @var Config
	 */
	public readonly Config $settings;

	/**
	 * The lines of the extension that a person has judged.
	 *
	 * @var Config
	 */
	public readonly Config $exceptions;

	/**
	 * Which paths come into core, and where.
	 *
	 * @var Layout
	 */
	public readonly Layout $layout;

	/**
	 * The core checkout.
	 *
	 * @var Core
	 */
	public readonly Core $core;

	/**
	 * The parser for scripts.
	 *
	 * @var ScriptParser
	 */
	public readonly ScriptParser $scripts;

	/**
	 * Path of the tooling folder in core.
	 *
	 * @var string
	 */
	public readonly string $path;

	/**
	 * Opens the checkout around the tooling folder.
	 *
	 * @param string      $folder The tooling folder.
	 * @param string|null $other  The clone of the extension, if the command line names one.
	 */
	public function __construct( public readonly string $folder, private readonly ?string $other = null ) {
		$this->extension  = Config::read( "$folder/config/extension.json" );
		$this->settings   = Config::read( "$folder/config/rewriter.json" );
		$this->exceptions = Config::read( "$folder/config/exceptions.json" );
		$this->layout     = new Layout( Config::read( "$folder/config/layout.json" ) );
		$this->core       = new Core( dirname( $folder, 2 ) );
		$this->path       = substr( $folder, strlen( $this->core->folder ) + 1 );
		$this->scripts    = new ScriptParser();
	}

	/**
	 * The clone of the extension: the one on the command line, the one in the environment, or the folder beside core.
	 */
	public function clone_of_the_extension(): Extension {
		$given  = $this->other ?? (string) getenv( 'WOOPAYMENTS_PORT_EXTENSION' );
		$folder = '' === $given ? dirname( $this->core->folder ) . '/woocommerce-payments' : $given;
		return new Extension( $folder, '' === $given ? '../woocommerce-payments' : $given, $this->extension->text( 'branch' ), $this->extension->text( 'url' ) );
	}

	/**
	 * The converter of extension commits.
	 */
	public function converter(): Converter {
		$proposer = new NameProposer( Config::read( "$this->folder/config/names.json" ), $this->layout, $this->settings->texts( 'old_namespaces' ) );
		$rewriter = new Rewriter( $this->settings, $this->layout, "$this->folder/templates", $proposer, $this->scripts );
		return new Converter( $this->clone_of_the_extension()->git, $rewriter, $this->layout, $this->settings->text( 'main_file' ), $this->exceptions );
	}

	/**
	 * The name table in the tooling folder.
	 */
	public function names(): NameTable {
		return NameTable::from_folder( "$this->folder/data", $this->settings );
	}

	/**
	 * The name table as a core commit has it.
	 *
	 * @param string $commit Core commit.
	 */
	public function names_at( string $commit ): NameTable {
		return NameTable::from_commit( $this->core->git, $commit, "$this->path/data", $this->settings );
	}

	/**
	 * Whether a core commit has WooPayments' code, which the import brings. The file that the tool generates tells.
	 *
	 * @param string $commit Core commit.
	 */
	public function has_code( string $commit ): bool {
		return null !== $this->core->git->show( $commit, ( new OldNamesFile( $this->settings, '' ) )->path() );
	}

	/**
	 * The rewriter of references in commit messages.
	 */
	public function references(): ReferenceRewriter {
		return new ReferenceRewriter( $this->pull_requests(), Config::read_rows( "$this->folder/data/reference-exceptions.json" ), $this->extension->text( 'repository' ) );
	}

	/**
	 * The list of pull request numbers.
	 */
	public function pull_requests(): PullRequestList {
		$list = Json::read( "$this->folder/data/pull-numbers.json" );
		Schema::check( 'pull-numbers.json', $list );
		return new PullRequestList( $list );
	}
}
