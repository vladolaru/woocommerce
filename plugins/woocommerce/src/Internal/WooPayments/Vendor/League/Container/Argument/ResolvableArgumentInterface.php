<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument;

interface ResolvableArgumentInterface extends ArgumentInterface
{
    public function getValue(): string;
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\ResolvableArgumentInterface', false ) || \class_alias( ResolvableArgumentInterface::class, 'WCPay\\Vendor\\League\\Container\\Argument\\ResolvableArgumentInterface', false );
