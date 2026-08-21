<?php

declare(strict_types=1);

namespace Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Argument;

class ResolvableArgument implements ResolvableArgumentInterface
{
    protected $value;

    public function __construct(string $value)
    {
        $this->value = $value;
    }

    public function getValue(): string
    {
        return $this->value;
    }
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Vendor\\League\\Container\\Argument\\ResolvableArgument', false ) || \class_alias( ResolvableArgument::class, 'WCPay\\Vendor\\League\\Container\\Argument\\ResolvableArgument', false );
