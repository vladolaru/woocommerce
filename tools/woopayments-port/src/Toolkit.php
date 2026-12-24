<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

use Automattic\WooCommerce\WooPaymentsPort\Git\Checkout;
use Automattic\WooCommerce\WooPaymentsPort\Git\Workshop;
use Automattic\WooCommerce\WooPaymentsPort\Messages\PullRequestList;
use Automattic\WooCommerce\WooPaymentsPort\Messages\ReferenceRewriter;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameProposer;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewriter;
use Automattic\WooCommerce\WooPaymentsPort\Trees\TreeStore;

/**
 * Builds the parts the commands use from the tooling folder. The tool always works on the core checkout this folder is in.
 */
final class Toolkit {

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
	 * @var Checkout
	 */
	public readonly Checkout $checkout;

	/**
	 * The private repository where the work happens.
	 *
	 * @var Workshop
	 */
	public readonly Workshop $workshop;

	/**
	 * The rewritten extension commits.
	 *
	 * @var TreeStore
	 */
	public readonly TreeStore $trees;

	/**
	 * Whether this is the tool that people reviewed.
	 *
	 * @var SelfCheck
	 */
	public readonly SelfCheck $self_check;

	/**
	 * Path of the tooling folder in core.
	 *
	 * @var string
	 */
	public readonly string $path;

	/**
	 * Opens the checkout around the tooling folder.
	 *
	 * @param string $folder The tooling folder.
	 */
	public function __construct( public readonly string $folder ) {
		$this->extension  = Config::read( "$folder/config/extension.json" );
		$this->settings   = Config::read( "$folder/config/rewriter.json" );
		$this->exceptions = Config::read( "$folder/config/exceptions.json" );
		$this->layout     = new Layout( Config::read( "$folder/config/layout.json" ) );
		$root             = dirname( $folder, 2 );
		if ( ! file_exists( "$root/.git" ) ) {
			throw new Stopped( "$root is not a git checkout. The tool works on the core checkout it sits in, as tools/woopayments-port." );
		}
		$this->path     = substr( $folder, strlen( $root ) + 1 );
		$this->checkout = new Checkout( $root );
		$work_folder    = Workshop::default_folder( $root );
		$is_new         = ! is_dir( $work_folder );
		$this->workshop = new Workshop( $work_folder, $this->checkout->objects() );
		if ( $is_new ) {
			fwrite( STDERR, "First run here: the tool made its work folder, $work_folder. It keeps the extension's history and its own results there, never in your checkout. To have it elsewhere, delete it and set WOOPAYMENTS_PORT_WORKSHOP to a folder.\n" );
		}
		$this->self_check = new SelfCheck( $folder, $this->path, $this->checkout, $this->workshop );
		$proposer         = new NameProposer( Config::read( "$folder/config/names.json" ), $this->layout, $this->settings->texts( 'old_namespaces' ) );
		$this->trees      = new TreeStore( $this->workshop, new Rewriter( $this->settings, $this->layout, "$folder/templates", $proposer ), $this->layout, $this->settings, $this->exceptions, $folder );
	}

	/**
	 * The name table in the tooling folder.
	 */
	public function names(): NameTable {
		return NameTable::from_folder( "$this->folder/data", $this->settings->text( 'namespace' ) );
	}

	/**
	 * The name table as a core commit has it. Ports use the one of the commit they go on top of, so `verify` can find it again.
	 *
	 * @param string $commit Core commit.
	 */
	public function names_at( string $commit ): NameTable {
		return NameTable::from_commit( $this->workshop->git, $commit, "$this->path/data", $this->settings->text( 'namespace' ) );
	}

	/**
	 * The rewriter of references in commit messages.
	 */
	public function references(): ReferenceRewriter {
		$exceptions = array();
		foreach ( Config::read_rows( "$this->folder/data/reference-exceptions.json" ) as $row ) {
			$exceptions[] = array(
				'commit'      => $row->text( 'commit' ),
				'text'        => $row->text( 'text' ),
				'replacement' => $row->text( 'replacement' ),
			);
		}
		return new ReferenceRewriter( $this->pull_requests(), $exceptions, $this->extension->text( 'repository' ) );
	}

	/**
	 * The list of pull request numbers.
	 */
	public function pull_requests(): PullRequestList {
		return new PullRequestList( Json::read( "$this->folder/data/pull-numbers.json" ) );
	}

	/**
	 * The tool's version and fingerprint, for trailers and reports.
	 */
	public function version(): string {
		return ToolVersion::describe( $this->folder );
	}

	/**
	 * The full id of an extension commit.
	 *
	 * @param string|null $wanted A commit, or null for the newest one on the main branch.
	 */
	public function extension_commit( ?string $wanted ): string {
		if ( null === $wanted ) {
			return $this->workshop->extension_head();
		}
		return $this->workshop->git->id( "$wanted^{commit}" ) ?? throw new Stopped( "The extension commit $wanted is not known here." );
	}

	/**
	 * Where the extension is fetched from: the address in config/extension.json, or the one in the environment variable
	 * WOOPAYMENTS_PORT_EXTENSION, which can be the path of a clone on this machine. The commits are the same either way.
	 */
	public function extension_address(): string {
		$other = getenv( 'WOOPAYMENTS_PORT_EXTENSION' );
		return false === $other || '' === $other ? $this->extension->text( 'url' ) : $other;
	}

	/**
	 * The extension's main branch as the tool last read it: its name, where it was read and the commit it was at.
	 */
	public function main_branch(): string {
		$from = $this->workshop->extension_source();
		return $this->extension->text( 'branch' ) . " of $from, at " . substr( $this->workshop->extension_head(), 0, 12 ) . ( $this->extension->text( 'url' ) === $from ? '' : ' (not the address in config/extension.json)' );
	}

	/**
	 * Fetches the extension, unless told to use what is there.
	 *
	 * @param bool $offline Whether to use the last fetched state.
	 */
	public function update_extension( bool $offline ): void {
		if ( ! $offline ) {
			if ( null === $this->workshop->git->id( Workshop::EXTENSION ) ) {
				fwrite( STDERR, "Downloading the extension's whole history from {$this->extension_address()}, about 100 MB. This prints nothing until it is done. If you stop it, the next run starts over.\n" );
			}
			$this->workshop->fetch_extension( $this->extension_address(), $this->extension->text( 'branch' ) );
		}
	}
}
