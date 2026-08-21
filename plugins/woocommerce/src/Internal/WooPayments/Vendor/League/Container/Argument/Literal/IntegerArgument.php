<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument\Literal;

use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument\LiteralArgument;

class IntegerArgument extends LiteralArgument
{
    public function __construct(int $value)
    {
        parent::__construct($value, LiteralArgument::TYPE_INT);
    }
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\Literal\\IntegerArgument', false ) || \class_alias( IntegerArgument::class, 'WCPay\\Vendor\\League\\Container\\Argument\\Literal\\IntegerArgument', false );
