<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli;

/**
 * Puts the text for a pull request into the sections of core's template, .github/PULL_REQUEST_TEMPLATE.md.
 */
final class PullRequestText {

	/**
	 * The whole description.
	 *
	 * @param string       $changes   What the pull request does, as Markdown.
	 * @param list<string> $steps     The testing steps the tool can write.
	 * @param string       $changelog What to say about the changelog entry.
	 */
	public static function fill( string $changes, array $steps, string $changelog ): string {
		$steps[]  = '<!-- Write the steps that show the change in a store. The extension\'s pull request has steps for the extension; its menus and its plugin are not the same here. -->';
		$numbered = '';
		foreach ( $steps as $number => $step ) {
			$numbered .= ( $number + 1 ) . ". $step\n";
		}
		return "### Changes proposed in this Pull Request:\n\n" . rtrim( $changes ) . "\n\n"
			. "<!-- Begin testing instructions -->\n\n### How to test the changes in this Pull Request:\n\n$numbered\n<!-- End testing instructions -->\n\n"
			. "### Milestone\n\n<!-- milestone-target-selection -->\n- [ ] Automatically assign milestone for the **[next WooCommerce version](../blob/trunk/plugins/woocommerce/woocommerce.php#L6)**\n<!-- /milestone-target-selection -->\n\n"
			. "### Changelog entry\n\n$changelog\n\n"
			. "### Use of AI Tools\n\n<!-- The port tool uses no AI. Say here what else was used, for example to resolve conflicts. -->\n";
	}
}
