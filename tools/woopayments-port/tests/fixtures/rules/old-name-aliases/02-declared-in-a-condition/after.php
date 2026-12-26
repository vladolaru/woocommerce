<?php
if ( interface_exists( 'Vendor' ) ) {
	interface WC_Payments_Account {}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \interface_exists( 'WC_Payments_Account', false ) || ! \interface_exists( Account::class, false ) || \class_alias( Account::class, 'WC_Payments_Account', false );
