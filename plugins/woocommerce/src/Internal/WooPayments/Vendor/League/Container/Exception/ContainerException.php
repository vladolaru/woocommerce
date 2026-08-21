<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Exception;

use Automattic\WooCommerce\Internal\WooPayments\Vendor\Psr\Container\ContainerExceptionInterface;
use RuntimeException;

class ContainerException extends RuntimeException implements ContainerExceptionInterface
{
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Vendor\\League\\Container\\Exception\\ContainerException', false ) || \class_alias( ContainerException::class, 'WCPay\\Vendor\\League\\Container\\Exception\\ContainerException', false );
