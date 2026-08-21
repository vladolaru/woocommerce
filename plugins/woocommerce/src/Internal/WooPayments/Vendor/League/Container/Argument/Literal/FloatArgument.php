<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument\Literal;

use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument\LiteralArgument;

class FloatArgument extends LiteralArgument
{
    public function __construct(float $value)
    {
        parent::__construct($value, LiteralArgument::TYPE_FLOAT);
    }
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\Literal\\FloatArgument', false ) || \class_alias( FloatArgument::class, 'WCPay\\Vendor\\League\\Container\\Argument\\Literal\\FloatArgument', false );
