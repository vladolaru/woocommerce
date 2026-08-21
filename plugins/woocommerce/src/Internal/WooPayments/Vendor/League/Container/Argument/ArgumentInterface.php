<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument;

interface ArgumentInterface
{
    /**
     * @return mixed
     */
    public function getValue();
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\ArgumentInterface', false ) || \class_alias( ArgumentInterface::class, 'WCPay\\Vendor\\League\\Container\\Argument\\ArgumentInterface', false );
