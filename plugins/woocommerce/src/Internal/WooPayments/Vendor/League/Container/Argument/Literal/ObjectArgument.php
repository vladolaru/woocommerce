<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument\Literal;

use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument\LiteralArgument;

class ObjectArgument extends LiteralArgument
{
    public function __construct(object $value)
    {
        parent::__construct($value, LiteralArgument::TYPE_OBJECT);
    }
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\Literal\\ObjectArgument', false ) || \class_alias( ObjectArgument::class, 'WCPay\\Vendor\\League\\Container\\Argument\\Literal\\ObjectArgument', false );
