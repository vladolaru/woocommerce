<?php

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\Psr\Container;

/**
 * No entry was found in the container.
 */
interface NotFoundExceptionInterface extends ContainerExceptionInterface
{
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\Vendor\\Psr\\Container\\NotFoundExceptionInterface', false ) || \class_alias( NotFoundExceptionInterface::class, 'WCPay\\Vendor\\Psr\\Container\\NotFoundExceptionInterface', false );
