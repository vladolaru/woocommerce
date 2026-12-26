<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Support;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;

/**
 * One example of one rule: tests/fixtures/rules/<rule>/<case>/ with before.php, after.php and case.json.
 *
 * The file before.php is put into the synthetic extension at the path in case.json, and only the edits of this one rule
 * are applied to it. So after.php shows what the rule does on its own. A folder `extension` beside them has more files.
 */
final class RuleCase {

	/**
	 * Holds the example.
	 *
	 * @param string $rule   Id of the rule.
	 * @param string $name   Name of the case.
	 * @param string $shows  What it shows, in a sentence.
	 * @param string $folder Its folder.
	 */
	private function __construct(
		public readonly string $rule,
		public readonly string $name,
		public readonly string $shows,
		private readonly string $folder,
	) {
	}

	/**
	 * All examples, by rule and case.
	 *
	 * @return array<string, self>
	 */
	public static function all(): array {
		$cases = array();
		foreach ( (array) glob( TinyExtension::FIXTURES . '/rules/*/*', GLOB_ONLYDIR ) as $folder ) {
			$folder = (string) $folder;
			$rule   = basename( dirname( $folder ) );
			$name   = basename( $folder );

			$cases[ "$rule/$name" ] = new self( $rule, $name, Config::read( "$folder/case.json" )->text( 'shows' ), $folder );
		}
		return $cases;
	}

	/**
	 * The file before the rule.
	 */
	public function before(): string {
		return (string) file_get_contents( "$this->folder/before.php" );
	}

	/**
	 * The file after the rule, as reviewed.
	 */
	public function expected(): string {
		return (string) file_get_contents( "$this->folder/after.php" );
	}

	/**
	 * Accepts a new output as the reviewed one.
	 *
	 * @param string $content The new content of after.php.
	 */
	public function accept( string $content ): void {
		file_put_contents( "$this->folder/after.php", $content );
	}

	/**
	 * The file after the rule, as the rewriter makes it now.
	 */
	public function run(): string {
		$case  = Config::read( "$this->folder/case.json" );
		$path  = $case->text( 'path' );
		$names = isset( Json::read( "$this->folder/case.json" )['names'] ) ? $case->map( 'names' ) : array();
		$more  = is_dir( "$this->folder/extension" ) ? Folders::read( "$this->folder/extension" ) : array();
		$edits = TinyExtension::rewrite( array( $path => $this->before() ) + $more, $names )->edits[ $path ] ?? array();
		return Edit::apply( $this->before(), array_values( array_filter( $edits, fn( Edit $edit ): bool => $edit->rule === $this->rule ) ), $path );
	}
}
