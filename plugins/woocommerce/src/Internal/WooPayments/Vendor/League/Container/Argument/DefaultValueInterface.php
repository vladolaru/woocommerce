<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument;

interface DefaultValueInterface extends ArgumentInterface
{
    /**
     * @return mixed
     */
    public function getDefaultValue();
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\DefaultValueInterface', false ) || \class_alias( DefaultValueInterface::class, 'WCPay\\Vendor\\League\\Container\\Argument\\DefaultValueInterface', false );
