<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument\Literal;

use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument\LiteralArgument;

class StringArgument extends LiteralArgument
{
    public function __construct(string $value)
    {
        parent::__construct($value, LiteralArgument::TYPE_STRING);
    }
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\Literal\\StringArgument', false ) || \class_alias( StringArgument::class, 'WCPay\\Vendor\\League\\Container\\Argument\\Literal\\StringArgument', false );
