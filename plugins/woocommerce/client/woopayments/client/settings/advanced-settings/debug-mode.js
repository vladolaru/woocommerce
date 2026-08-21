/**
 * External dependencies
 */
import { CheckboxControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

/**
 * Internal dependencies
 */
import { useDebugLog, useDevMode } from 'wcpay/data/settings';

const DebugMode = () => {
	const isDevModeEnabled = useDevMode();
	const [ isLoggingChecked, setIsLoggingChecked ] = useDebugLog();

	return (
		<>
			<h4>{ __( 'Debug mode', 'woocommerce' ) }</h4>
			<CheckboxControl
				label={
					isDevModeEnabled
						? __(
								'Log error messages (defaulted on for test accounts)',
								'woocommerce'
						  )
						: __( 'Log error messages', 'woocommerce' )
				}
				help={ __(
					'When enabled, payment error logs will be saved to WooCommerce > Status > Logs.',
					'woocommerce'
				) }
				disabled={ isDevModeEnabled }
				checked={ isDevModeEnabled || isLoggingChecked }
				onChange={ setIsLoggingChecked }
				__nextHasNoMarginBottom
			/>
		</>
	);
};

export default DebugMode;
