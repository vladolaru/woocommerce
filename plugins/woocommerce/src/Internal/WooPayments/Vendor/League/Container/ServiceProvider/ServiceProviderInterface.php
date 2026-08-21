<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\ServiceProvider;

use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\ContainerAwareInterface;

interface ServiceProviderInterface extends ContainerAwareInterface
{
    public function getIdentifier(): string;
    public function provides(string $id): bool;
    public function register(): void;
    public function setIdentifier(string $id): ServiceProviderInterface;
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\Vendor\\League\\Container\\ServiceProvider\\ServiceProviderInterface', false ) || \class_alias( ServiceProviderInterface::class, 'WCPay\\Vendor\\League\\Container\\ServiceProvider\\ServiceProviderInterface', false );
