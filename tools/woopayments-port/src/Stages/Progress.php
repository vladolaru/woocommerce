<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The stages of one command, in order, and what each one that ended says. All text and JSON of such a command is made here.
 */
final class Progress {

	/**
	 * The results so far.
	 *
	 * @var list<StageResult>
	 */
	private array $results = array();

	/**
	 * Starts a command.
	 *
	 * @param string       $title  The command and what it works on. A stage that knows more changes it.
	 * @param list<string> $stages The names of its stages, in order.
	 */
	public function __construct( public string $title, private readonly array $stages ) {
	}

	/**
	 * Notes the result of the next stage, and gives it back.
	 *
	 * @template T of StageResult
	 * @param StageResult $result The result.
	 * @phpstan-param T $result
	 * @phpstan-return T
	 */
	public function add( StageResult $result ): StageResult {
		$this->results[] = $result;
		return $result;
	}

	/**
	 * Ends the command at the stage that could not go on.
	 *
	 * @param Stopped $reason Why, and what to do.
	 */
	public function stopped( Stopped $reason ): Result {
		$lines = explode( "\n", $reason->getMessage() );
		$this->add( new StageResult( StageResult::STOP, (string) array_shift( $lines ), $lines ) );
		return $this->ended( ExitCode::STOPPED );
	}

	/**
	 * Ends the command.
	 *
	 * @param int $status One of the ExitCode constants.
	 */
	public function ended( int $status ): Result {
		$text   = "$this->title\n";
		$stages = array();
		foreach ( $this->results as $number => $result ) {
			$text .= rtrim( sprintf( '%d %-8s %-5s %s', $number + 1, $this->stages[ $number ], $result->status, $result->headline ) ) . "\n";
			foreach ( $result->details as $detail ) {
				$text .= rtrim( '   ' . str_replace( "\n", "\n   ", $detail ) ) . "\n";
			}
			$stages[] = array(
				'stage'    => $this->stages[ $number ],
				'status'   => $result->status,
				'headline' => $result->headline,
				'details'  => $result->details,
			) + $result->facts;
		}
		$facts = array(
			'title'     => $this->title,
			'exit_code' => $status,
			'stages'    => $stages,
		);
		return new Result( $status, $text, $facts );
	}
}
