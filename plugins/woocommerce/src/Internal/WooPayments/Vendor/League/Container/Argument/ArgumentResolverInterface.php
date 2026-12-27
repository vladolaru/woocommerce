<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument;

use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\ContainerAwareInterface;
use ReflectionFunctionAbstract;

interface ArgumentResolverInterface extends ContainerAwareInterface
{
    public function resolveArguments(array $arguments): array;
    public function reflectArguments(ReflectionFunctionAbstract $method, array $args = []): array;
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\ArgumentResolverInterface', false ) || \class_alias( ArgumentResolverInterface::class, 'WCPay\\Vendor\\League\\Container\\Argument\\ArgumentResolverInterface', false );
