<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages;

use Automattic\WooCommerce\WooPaymentsPort\Git\Extension;
use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * The change of one extension pull request, and the message that its port gets.
 */
final class Change {

	/**
	 * Holds the facts.
	 *
	 * @param string                     $commit    The extension commit.
	 * @param string                     $before    The commit before it on the extension's main line, or where its branch left that.
	 * @param bool                       $is_merged Whether the extension's main branch has it.
	 * @param int|null                   $number    Number of its pull request, from the end of the subject.
	 * @param string                     $title     The first line of the message, without the pull request.
	 * @param string                     $message   Message of the port: the extension's, with harmless references, and the trailers.
	 * @param array<string, string|null> $trailers  The trailers in it.
	 * @param array<string, string>      $author    The GIT_AUTHOR_* variables.
	 * @param array<int|string, string>  $paths     What happened to each extension path: A, M, D or T.
	 */
	private function __construct(
		public readonly string $commit,
		public readonly string $before,
		public readonly bool $is_merged,
		public readonly ?int $number,
		public readonly string $title,
		public readonly string $message,
		public readonly array $trailers,
		public readonly array $author,
		public readonly array $paths,
	) {
	}

	/**
	 * Reads a commit of the extension. One that is not on the main line stands for its whole branch up to there.
	 *
	 * @param Toolkit   $tool      The tool's parts.
	 * @param Extension $extension The clone of the extension.
	 * @param string    $commit    Full commit id.
	 */
	public static function read( Toolkit $tool, Extension $extension, string $commit ): self {
		$git        = $extension->git;
		$references = $tool->references();
		$message    = explode( "\n\n", $git->run( array( 'cat-file', 'commit', $commit ) ), 2 )[1] ?? '';
		$number     = Extension::number( $message );
		$text       = $references->rewrite( $message, $commit );
		$since      = $extension->branch_start( $commit );
		$before     = $since ?? (string) $git->id( "$commit^1" );
		$trailers   = array(
			Trailers::PULL_REQUEST => null === $number ? null : $references->pull_request_address( $number ),
			Trailers::COMMIT       => $commit,
			Trailers::SINCE        => $since,
			Trailers::TOOL         => Toolkit::VERSION,
		);
		$author     = explode( "\0", trim( $git->run( array( 'log', '-1', '--no-show-signature', '--encoding=UTF-8', '--date=raw', '--format=%an%x00%ae%x00%ad', $commit ) ) ) );
		return new self(
			$commit,
			$before,
			$extension->has_merged( $commit ),
			$number,
			(string) preg_replace( '~\s*\(https://redirect\.github\.com/\S+/issues/\d+\)\s*$~', '', explode( "\n", $text, 2 )[0] ),
			Trailers::add( $text, $trailers ),
			$trailers,
			array_combine( array( 'GIT_AUTHOR_NAME', 'GIT_AUTHOR_EMAIL', 'GIT_AUTHOR_DATE' ), $author ),
			$git->changes( $before, $commit )
		);
	}

	/**
	 * Whether a change has anything for core. `port` and `list` both ask this, so they cannot disagree. Core does not carry the
	 * extension's main file, but the code that starts the built-in may need the same change.
	 *
	 * @param array<int|string, string> $paths     The extension paths it touches, as keys.
	 * @param Layout                    $layout    Which of them core carries.
	 * @param string                    $main_file The extension's main file.
	 */
	public static function is_for_core( array $paths, Layout $layout, string $main_file ): bool {
		return isset( $paths[ $main_file ] ) || array() !== array_filter( array_map( 'strval', array_keys( $paths ) ), $layout->is_carried( ... ) );
	}

	/**
	 * A short name for files and branches: the pull request number, or the start of the commit id.
	 */
	public function short_name(): string {
		return (string) ( $this->number ?? substr( $this->commit, 0, 8 ) );
	}

	/**
	 * What to call it in the output.
	 */
	public function label(): string {
		return ( null === $this->number ? $this->short_name() : "#$this->number" ) . "  $this->title";
	}

	/**
	 * Changed paths that pass a test.
	 *
	 * @param callable(string): bool $test The test.
	 * @return list<string>
	 */
	public function paths( callable $test ): array {
		return array_values( array_filter( array_map( 'strval', array_keys( $this->paths ) ), $test ) );
	}
}
