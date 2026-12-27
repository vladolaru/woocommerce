<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Support;

/**
 * Two small repositories in a temporary folder: the synthetic extension with some pull requests, and a core checkout with
 * a copy of this package set up to port them. The commands run as a developer runs them, in their own process.
 */
final class Scenario {

	/**
	 * The core checkout.
	 *
	 * @var string
	 */
	public readonly string $core;

	/**
	 * The extension's repository, where its pull requests are merged.
	 *
	 * @var string
	 */
	public readonly string $extension;

	/**
	 * The engineer's clone of it, beside core. It has everything that commit() makes there.
	 *
	 * @var string
	 */
	public readonly string $clone;

	/**
	 * Extension commits by name: base, account, new-class, removed-only, plumbing, conflict.
	 *
	 * @var array<string, string>
	 */
	public readonly array $commits;

	/**
	 * Environment of every process.
	 *
	 * @var array<string, string>
	 */
	public array $environment;

	/**
	 * Options for PHP when it runs the tool.
	 *
	 * @var list<string>
	 */
	public array $php = array();

	/**
	 * When the last extension commit was made.
	 *
	 * @var int
	 */
	private int $time = 1700000000;

	/**
	 * The git tree that the synthetic extension becomes. It is the same in every scenario, so it is made once.
	 *
	 * @var string
	 */
	private static string $known_tree = '';

	/**
	 * Makes the repositories.
	 */
	public function __construct() {
		$folder            = Folders::make();
		$this->core        = "$folder/core";
		$this->extension   = "$folder/extension";
		$this->clone       = "$folder/woocommerce-payments";
		$this->environment = array(
			'WOOPAYMENTS_PORT_WORKSHOP'  => "$folder/workshops",
			'GIT_CONFIG_GLOBAL'          => '/dev/null',
			'GIT_CONFIG_NOSYSTEM'        => '1',
			'GIT_AUTHOR_NAME'            => 'Core Developer',
			'GIT_AUTHOR_EMAIL'           => 'developer@example.invalid',
			'GIT_COMMITTER_NAME'         => 'Core Developer',
			'GIT_COMMITTER_EMAIL'        => 'developer@example.invalid',
			'GIT_AUTHOR_DATE'            => '1800000000 +0000',
			'GIT_COMMITTER_DATE'         => '1800000000 +0000',
			// Empty, so that the tool looks beside core.
			'WOOPAYMENTS_PORT_EXTENSION' => '',
		) + array_filter( getenv(), static fn( string $name ): bool => ! str_starts_with( $name, 'GIT_' ), ARRAY_FILTER_USE_KEY );
		mkdir( $this->core );
		mkdir( $this->extension );
		$this->git_in( $this->extension, 'init', '-q', '-b', 'develop' );
		$this->git_in( $folder, 'clone', '-q', $this->extension, $this->clone );
		$this->commits = $this->make_extension();
		$this->make_core( "$folder/origin.git" );
		if ( '' === self::$known_tree ) {
			self::$known_tree = 1 === preg_match( '/ becomes tree ([0-9a-f]{40}),/', $this->tool( 'rewrite', $this->commits['base'] )[1], $found ) ? $found[1] : '';
		}
		$this->set(
			'known_result',
			array(
				'commit' => $this->commits['base'],
				'tree'   => self::$known_tree,
			)
		);
		$this->git( 'push', '-q', 'origin', 'trunk' );
	}

	/**
	 * Runs the tool.
	 *
	 * @param string ...$arguments The arguments.
	 * @return array{int, string, string} Exit code, everything it printed, and only what it printed to standard output.
	 */
	public function tool( string ...$arguments ): array {
		return $this->process( array( PHP_BINARY, ...$this->php, "$this->core/tools/woopayments-port/bin/woopayments-port", ...array_values( $arguments ) ) );
	}

	/**
	 * Runs git in the core checkout.
	 *
	 * @param string ...$arguments The arguments.
	 */
	public function git( string ...$arguments ): string {
		return $this->git_in( $this->core, ...$arguments );
	}

	/**
	 * Runs git in a repository.
	 *
	 * @param string $repository The repository.
	 * @param string ...$arguments The arguments.
	 */
	public function git_in( string $repository, string ...$arguments ): string {
		// Without its maintenance, which git starts in the background after a commit: its lock file would come and go during a test.
		[ $status, $output ] = $this->process( array( 'git', '-C', $repository, '-c', 'maintenance.auto=false', ...array_values( $arguments ) ) );
		if ( 0 !== $status ) {
			throw new \RuntimeException( 'git ' . implode( ' ', $arguments ) . ": $output" );
		}
		return trim( $output );
	}

	/**
	 * Commits files in a repository. In the extension each commit has another author than committer, and a time of its own.
	 *
	 * @param string                     $repository The repository.
	 * @param string                     $message    Commit message.
	 * @param array<string, string|null> $files      Contents by path; null removes a file.
	 * @return string The commit.
	 */
	public function commit( string $repository, string $message, array $files ): string {
		foreach ( array_keys( $files, null, true ) as $path ) {
			unlink( "$repository/$path" );
		}
		Folders::write( $repository, array_filter( $files, 'is_string' ) );
		$this->git_in( $repository, 'add', '-A' );
		$developer = $this->environment;
		if ( $repository === $this->extension ) {
			$this->time       += 60;
			$this->environment = array(
				'GIT_AUTHOR_NAME'     => 'Ext Author',
				'GIT_AUTHOR_EMAIL'    => 'author@example.invalid',
				'GIT_AUTHOR_DATE'     => "$this->time +0100",
				'GIT_COMMITTER_NAME'  => 'Ext Merger',
				'GIT_COMMITTER_EMAIL' => 'merger@example.invalid',
				'GIT_COMMITTER_DATE'  => ( $this->time + 1 ) . ' +0200',
			) + $developer;
		}
		$this->git_in( $repository, 'commit', '-q', '--cleanup=verbatim', '-m', $message );
		$this->environment = $developer;
		if ( $repository === $this->extension ) {
			$this->git_in( $this->clone, 'fetch', '-q', 'origin' );
		}
		return $this->git_in( $repository, 'rev-parse', 'HEAD' );
	}

	/**
	 * Puts the rewritten extension into core as one plain commit. Ports need no more than that, so their tests do not depend
	 * on the code of the import.
	 */
	public function start_with_the_code(): void {
		$folder              = dirname( $this->core ) . '/start';
		[ $status, $output ] = $this->tool( 'rewrite', $this->commits['base'], '--export', $folder );
		if ( 0 !== $status ) {
			throw new \RuntimeException( $output );
		}
		$this->commit( $this->core, 'Start with WooPayments', array_filter( Folders::read( $folder ), static fn( string $path ): bool => ! str_contains( $path, '/Retired/' ), ARRAY_FILTER_USE_KEY ) );
	}

	/**
	 * Changes one setting in config/extension.json and commits the file.
	 *
	 * @param string $name  Name of the setting.
	 * @param mixed  $value Its new value.
	 */
	public function set( string $name, mixed $value ): void {
		$file    = 'tools/woopayments-port/config/extension.json';
		$setting = (array) json_decode( (string) file_get_contents( "$this->core/$file" ), true );
		if ( ( $setting[ $name ] ?? null ) === $value ) {
			return;
		}
		$setting[ $name ] = $value;
		$this->commit( $this->core, "Set $name", array( $file => (string) json_encode( $setting ) ) );
	}

	/**
	 * The extension's history.
	 *
	 * @return array<string, string>
	 */
	private function make_extension(): array {
		$account                 = 'includes/class-wc-payments-account.php';
		$code                    = Folders::read( TinyExtension::FIXTURES . '/extension' );
		$new_line                = static fn( string $country ): string => str_replace( "return 'US';", "return '$country';", $code[ $account ] );
		$this->commit( $this->extension, 'Start (#1)', array( 'includes/class-old.php' => "<?php\n// Gone before the import.\n" ) );
		$commits                 = array( 'base' => $this->commit( $this->extension, "Add the code (#2)\n\nFixes #1", $code + array( 'includes/class-old.php' => null ) ) );
		$commits['account']      = $this->commit(
			$this->extension,
			"Use another country (#3)\n\nThanks @someone.\n\nCo-authored-by: Second Author <second@example.invalid>",
			array(
				$account                => $new_line( 'CA' ),
				'changelog/fix-country' => "Significance: patch\nType: fix\n\nUse the right country.\n",
			)
		);
		$commits['new-class']    = $this->commit( $this->extension, 'Add a service (#4)', array( 'includes/class-wc-payments-fee-service.php' => "<?php\n/**\n * Fees.\n */\n\nclass WC_Payments_Fee_Service {\n}\n" ) );
		$commits['removed-only'] = $this->commit( $this->extension, 'Change retired code (#5)', array( 'includes/retired/class-wc-payments-retired.php' => "<?php\nclass WC_Payments_Retired {\n\tconst A = 1;\n}\n" ) );
		$commits['plumbing']     = $this->commit( $this->extension, 'Bump a package (#6)', array( 'package.json' => "{}\n" ) );
		$commits['conflict']     = $this->commit( $this->extension, "Use a third country (#7)\n\n# Why\n\n\nIt is closer.  \n", array( $account => $new_line( 'FR' ) ) );
		return $commits;
	}

	/**
	 * A core checkout with this package in it, and an origin to push to. The real prerequisites stay out: they are patches for
	 * files that the synthetic extension does not have. What people change in config/extension.json has a value of its own here,
	 * so that such a change breaks no test.
	 *
	 * @param string $origin Path of the origin.
	 */
	private function make_core( string $origin ): void {
		$this->git( 'init', '-q', '-b', 'trunk' );
		$tool = "$this->core/tools/woopayments-port";
		foreach ( array( 'bin', 'src', 'config', 'templates', 'docs' ) as $folder ) {
			Folders::write( "$tool/$folder", Folders::read( TinyExtension::PACKAGE . "/$folder" ) );
		}
		$package = static fn( string $file ): string => (string) file_get_contents( TinyExtension::PACKAGE . "/$file" );
		$setting = (array) json_decode( $package( 'config/extension.json' ), true );
		Folders::write(
			$tool,
			array(
				'config/extension.json'          => (string) json_encode(
					array(
						'import_base'      => $this->commits['base'],
						'import_tip'       => $this->commits['base'],
						'prerequisites'    => array(),
						'must_be_there'    => array(),
						'must_be_gone'     => array(),
						'released_in_core' => false,
					) + $setting
				),
				'config/layout.json'             => TinyExtension::layout_file(),
				'data/name-table.json'           => (string) file_get_contents( TinyExtension::FIXTURES . '/name-table.json' ),
				'data/reference-exceptions.json' => '[]',
				'composer.lock'                  => $package( 'composer.lock' ),
				'README.md'                      => $package( 'README.md' ),
				'.gitignore'                     => "/vendor\n",
				'../../.gitignore'               => "/node_modules\n",
			)
		);
		symlink( (string) realpath( TinyExtension::PACKAGE . '/vendor' ), "$tool/vendor" );
		symlink( self::node_modules(), "$this->core/node_modules" );
		$this->commit( $this->core, 'Core', array( 'plugins/woocommerce/woocommerce.php' => "<?php\n" ) );
		$this->git( 'init', '-q', '--bare', $origin );
		$this->git( 'remote', 'add', 'origin', $origin );
	}

	/**
	 * The folder where Node finds TypeScript for this package: in the package or in a folder around it, as core's workspace has it.
	 */
	public static function node_modules(): string {
		$folder = (string) realpath( TinyExtension::PACKAGE );
		while ( ! is_dir( "$folder/node_modules/typescript" ) && dirname( $folder ) !== $folder ) {
			$folder = dirname( $folder );
		}
		return "$folder/node_modules";
	}

	/**
	 * Runs a process.
	 *
	 * @param list<string> $command The command.
	 * @return array{int, string, string} Exit code, everything it printed, and only what it printed to standard output.
	 */
	public function process( array $command ): array {
		$output = tmpfile();
		$errors = tmpfile();
		if ( false === $output || false === $errors ) {
			throw new \RuntimeException( 'No temporary file.' );
		}
		$process = proc_open( $command, array( array( 'file', '/dev/null', 'r' ), $output, $errors ), $pipes, null, $this->environment );
		$status  = false === $process ? -1 : proc_close( $process );
		rewind( $output );
		rewind( $errors );
		$printed = (string) stream_get_contents( $output );
		return array( $status, stream_get_contents( $errors ) . $printed, $printed );
	}
}
