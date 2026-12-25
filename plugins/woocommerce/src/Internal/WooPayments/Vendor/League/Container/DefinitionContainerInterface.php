<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container;

use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Definition\DefinitionInterface;
use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Inflector\InflectorInterface;
use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\ServiceProvider\ServiceProviderInterface;
use Automattic\WooCommerce\Internal\WooPayments\Vendor\Psr\Container\ContainerInterface;

interface DefinitionContainerInterface extends ContainerInterface
{
    public function add(string $id, $concrete = null): DefinitionInterface;
    public function addServiceProvider(ServiceProviderInterface $provider): self;
    public function addShared(string $id, $concrete = null): DefinitionInterface;
    public function extend(string $id): DefinitionInterface;
    public function getNew($id);
    public function inflector(string $type, ?callable $callback = null): InflectorInterface;
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\Vendor\\League\\Container\\DefinitionContainerInterface', false ) || \class_alias( DefinitionContainerInterface::class, 'WCPay\\Vendor\\League\\Container\\DefinitionContainerInterface', false );
