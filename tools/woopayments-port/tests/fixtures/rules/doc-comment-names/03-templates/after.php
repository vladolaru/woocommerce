<?php
namespace WCPay\Exceptions;

/**
 * Collects things.
 *
 * @template T of \Automattic\WooCommerce\Internal\WooPayments\Account
 * @template Both of \Automattic\WooCommerce\Internal\WooPayments\Account|null = \Automattic\WooCommerce\Internal\WooPayments\Account Text about WC_Payments_Account.
 * @template Standard=\Automattic\WooCommerce\Internal\WooPayments\Account
 * @template-covariant Out of array<string, \Automattic\WooCommerce\Internal\WooPayments\Account>
 * @phpstan-template-contravariant In of \Automattic\WooCommerce\Internal\WooPayments\Account
 * @psalm-template Other as \Automattic\WooCommerce\Internal\WooPayments\Account
 * @template Above super \Automattic\WooCommerce\Internal\WooPayments\Account
 * @template Plain
 */
class Collector {}
