### Changes proposed in this Pull Request:

Ports https://redirect.github.com/Automattic/woocommerce-payments/pull/4 (extension commit `<extension commit>`) into the built-in WooPayments code. The extension commit is on the extension's main branch.

**What the tool did** (`woopayments-port 2.0.0`, on core commit `<core commit>`)
- Files: 3 added, 1 changed.

**What a person did or must check**
- No file collided with core's own changes.
- New name: `WC_Payments_Fee_Service` becomes `Automattic\WooCommerce\Internal\WooPayments\FeeService` (by the rules; review it like code, it cannot change later).

<!-- Begin testing instructions -->

### How to test the changes in this Pull Request:

1. Check the commit against the tool: `tools/woopayments-port/bin/woopayments-port verify <port>`. It counts the files that are exactly the extension's and lists the ones to read.
2. <!-- Write the steps that show the change in a store. The extension's pull request has steps for the extension; its menus and its plugin are not the same here. -->

<!-- End testing instructions -->

### Milestone

<!-- milestone-target-selection -->
- [ ] Automatically assign milestone for the **[next WooCommerce version](../blob/trunk/plugins/woocommerce/woocommerce.php#L6)**
<!-- /milestone-target-selection -->

### Changelog entry

The commit has the entry `plugins/woocommerce/changelog/woopayments-4`.

### Use of AI Tools

<!-- The port tool uses no AI. Say here what else was used, for example to resolve conflicts. -->

Ported from:

WooPayments-PR: https://redirect.github.com/Automattic/woocommerce-payments/pull/4
WooPayments-Commit: <extension commit>
WooPayments-Tool: woopayments-port 2.0.0
