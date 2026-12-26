<?php

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\Psr\Container;

use Throwable;

/**
 * Base interface representing a generic exception in a container.
 */
interface ContainerExceptionInterface extends Throwable
{
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\Vendor\\Psr\\Container\\ContainerExceptionInterface', false ) || \class_alias( ContainerExceptionInterface::class, 'WCPay\\Vendor\\Psr\\Container\\ContainerExceptionInterface', false );
