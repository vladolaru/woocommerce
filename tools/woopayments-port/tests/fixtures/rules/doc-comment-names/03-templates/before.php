<?php
namespace WCPay\Exceptions;

/**
 * Collects things.
 *
 * @template T of \WC_Payments_Account
 * @template Both of \WC_Payments_Account|null = \WC_Payments_Account Text about WC_Payments_Account.
 * @template Standard=\WC_Payments_Account
 * @template-covariant Out of array<string, \WC_Payments_Account>
 * @phpstan-template-contravariant In of \WC_Payments_Account
 * @psalm-template Other as \WC_Payments_Account
 * @template Above super \WC_Payments_Account
 * @template Plain
 */
class Collector {}
