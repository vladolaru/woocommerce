<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Exception;

use Automattic\WooCommerce\Internal\WooPayments\Vendor\Psr\Container\NotFoundExceptionInterface;
use InvalidArgumentException;

class NotFoundException extends InvalidArgumentException implements NotFoundExceptionInterface
{
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Vendor\\League\\Container\\Exception\\NotFoundException', false ) || \class_alias( NotFoundException::class, 'WCPay\\Vendor\\League\\Container\\Exception\\NotFoundException', false );
