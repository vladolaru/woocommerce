<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument\Literal;

use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument\LiteralArgument;

class BooleanArgument extends LiteralArgument
{
    public function __construct(bool $value)
    {
        parent::__construct($value, LiteralArgument::TYPE_BOOL);
    }
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\Literal\\BooleanArgument', false ) || \class_alias( BooleanArgument::class, 'WCPay\\Vendor\\League\\Container\\Argument\\Literal\\BooleanArgument', false );
