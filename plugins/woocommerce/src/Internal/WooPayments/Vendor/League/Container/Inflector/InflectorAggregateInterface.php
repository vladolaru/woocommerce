<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Inflector;

use IteratorAggregate;
use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\ContainerAwareInterface;

interface InflectorAggregateInterface extends ContainerAwareInterface, IteratorAggregate
{
    public function add(string $type, ?callable $callback = null): Inflector;
    public function inflect(object $object);
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\Vendor\\League\\Container\\Inflector\\InflectorAggregateInterface', false ) || \class_alias( InflectorAggregateInterface::class, 'WCPay\\Vendor\\League\\Container\\Inflector\\InflectorAggregateInterface', false );
