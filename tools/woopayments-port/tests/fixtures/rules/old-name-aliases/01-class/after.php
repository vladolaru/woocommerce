<?php
class WC_Payments_Account {}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Account', false ) || \class_alias( Account::class, 'WC_Payments_Account', false );
