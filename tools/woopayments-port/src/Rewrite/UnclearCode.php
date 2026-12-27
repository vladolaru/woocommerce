<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use PhpParser\Node;

/**
 * Collects the places where the rules do not know what the code means, so a run stops with all of them at once.
 *
 * A place that a person has judged is listed in config/exceptions.json, with the reason. The list it is on says what the
 * tool does with it.
 */
final class UnclearCode {

	/** The lists of config/exceptions.json that a place can be on, and what each one says about it. */
	public const LISTS = array(
		'code_in_class_files' => 'the file must stay a file that is included, because it does more than declare its class',
		'includes'            => 'what it includes is not a class file of the extension, and it is included at the right time',
		'paths'               => 'the path is right as it is written',
		'class_names'         => 'the text is a class name, and must change with the class',
		'plain_texts'         => 'the text must stay as it is',
		'hook_callbacks'      => 'the callback is given to a hook function, and must keep the old class name',
		'missing_names'       => 'the code is right when nothing has that name',
		'text_domains'        => 'the text domain is right as it is written',
		'test_code'           => 'a person changes the line in core',
	);

	/**
	 * The places found so far. The text of each is also its key, because several rules can meet the same one.
	 *
	 * @var array<string, string>
	 */
	private array $places = array();

	/**
	 * Lines that a row of the exceptions covers, keyed by list, file and text of the line. One row covers one line: the same
	 * text further down needs a row of its own.
	 *
	 * @var array<string, array<int, true>>
	 */
	private array $covered = array();

	/**
	 * Takes the reviewed exceptions.
	 *
	 * @param Config $exceptions The config/exceptions.json file.
	 */
	public function __construct( public readonly Config $exceptions ) {
	}

	/**
	 * Whether a person has put a line on a list.
	 *
	 * @param string $name   One of the lists in config/exceptions.json.
	 * @param string $path   The file.
	 * @param string $line   The line, without the space around it.
	 * @param int    $number Its number.
	 */
	public function is_listed( string $name, string $path, string $line, int $number ): bool {
		$key = "$name $path $line";
		if ( isset( $this->covered[ $key ][ $number ] ) ) {
			return true;
		}
		$rows = array_filter( $this->exceptions->rows( $name ), static fn( Config $row ): bool => $row->text( 'file' ) === $path && $row->text( 'line' ) === $line );
		if ( count( $rows ) <= count( $this->covered[ $key ] ?? array() ) ) {
			return false;
		}
		$this->covered[ $key ][ $number ] = true;
		return true;
	}

	/**
	 * Whether a person has put a line on a list. If not, the place counts as unclear.
	 *
	 * @param string                $name    One of the lists above.
	 * @param SourceFile|ScriptFile $file    The file.
	 * @param Node|int              $code    The code, of which the first line counts, or the number of that line.
	 * @param string                $problem What the tool cannot tell.
	 */
	public function is_judged( string $name, SourceFile|ScriptFile $file, Node|int $code, string $problem ): bool {
		$line = $code instanceof Node ? $code->getStartLine() : $code;
		if ( $this->is_listed( $name, $file->path, $file->line( $line ), $line ) ) {
			return true;
		}
		$this->add( $file, $code, $problem, 'Write it another way in the extension. Or, if ' . self::LISTS[ $name ] . ", add the line to \"$name\" in config/exceptions.json." );
		return false;
	}

	/**
	 * Notes a place that no exception can settle.
	 *
	 * @param SourceFile|ScriptFile $file    The file.
	 * @param Node|int              $code    The code, or the number of its line.
	 * @param string                $problem What the tool cannot tell.
	 * @param string                $todo    What a person should do.
	 */
	public function add( SourceFile|ScriptFile $file, Node|int $code, string $problem, string $todo ): void {
		$line  = $code instanceof Node ? $code->getStartLine() : $code;
		$place = "$file->path line $line: " . $file->line( $line ) . "\n  $problem\n  $todo";

		$this->places[ $place ] = $place;
	}

	/**
	 * Stops when there are unclear places.
	 */
	public function stop_if_any(): void {
		if ( $this->places ) {
			throw new Stopped( 'The tool has no rule for the code in ' . count( $this->places ) . " places, and it does not guess.\n\n" . implode( "\n\n", $this->places ) . "\n\nFor a port, a line that you add to config/exceptions.json goes first into the branch that the port is for, in a pull request of its own. A port that brings its own exception cannot be verified." );
		}
	}
}
