/**
 * External dependencies
 */
import React from 'react';
import { createInterpolateElement } from '@wordpress/element';
import { __ } from '@wordpress/i18n';

export const feedbackQuestion = __(
	'Did this report give you the information you needed?',
	'woocommerce'
);

export const thumbsUpLabel = __(
	'What did you use this report for? (optional)',
	'woocommerce'
);

export const thumbsDownLabel = __(
	"What's missing? (optional)",
	'woocommerce'
);

export const thumbsUpAriaLabel = __(
	'This report was helpful',
	'woocommerce'
);

export const thumbsDownAriaLabel = __(
	'This report was not helpful',
	'woocommerce'
);

export const reportFeedbackRatingAriaLabel = __(
	'Report feedback rating',
	'woocommerce'
);

export const closeAriaLabel = __(
	'Dismiss feedback survey',
	'woocommerce'
);
export const cancelLabel = __( 'Cancel', 'woocommerce' );
export const sendLabel = __( 'Send', 'woocommerce' );
export const submitErrorMessage = __(
	'Your feedback could not be sent. Please try again.',
	'woocommerce'
);
export const submitSuccessMessage = __(
	'Thanks for your feedback!',
	'woocommerce'
);

export const privacyDisclaimer = createInterpolateElement(
	__(
		'Your feedback will only be shared with WooCommerce and treated pursuant to our <a>privacy policy</a>.',
		'woocommerce'
	),
	{
		a: (
			// eslint-disable-next-line jsx-a11y/anchor-has-content
			<a
				href="https://automattic.com/privacy/"
				target="_blank"
				rel="noopener noreferrer"
			/>
		),
	}
);
