<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument;

interface LiteralArgumentInterface extends ArgumentInterface
{
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\LiteralArgumentInterface', false ) || \class_alias( LiteralArgumentInterface::class, 'WCPay\\Vendor\\League\\Container\\Argument\\LiteralArgumentInterface', false );
