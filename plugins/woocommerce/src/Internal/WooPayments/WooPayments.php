<?php
/**
 * Class WC_Payments
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

use Automattic\WooCommerce\Internal\WooPayments\Core\Mode;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;
use Automattic\WooCommerce\Internal\WooPayments\PluginManagement\AssetLocator;
use Automattic\WooCommerce\Internal\WooPayments\Migrations\AllowedPaymentRequestButtonTypesUpdate;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\UpePaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\WooPayTracker;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayUtilities;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayOrderStatusSync;
use Automattic\WooCommerce\Internal\WooPayments\SessionRateLimiter;
use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use Automattic\WooCommerce\Internal\WooPayments\Checkout;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\Service\CheckoutService;
use Automattic\WooCommerce\Internal\WooPayments\Core\CustomerServiceApi;
use Automattic\WooCommerce\Internal\WooPayments\Constants\PaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatePaymentPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\Abilities\AbilitiesRegistrar;
use Automattic\WooCommerce\Internal\WooPayments\Service\DisputeReadinessService;
use Automattic\WooCommerce\Internal\WooPayments\Service\Level3Service;
use Automattic\WooCommerce\Internal\WooPayments\Service\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayScheduler;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPaySession;
use Automattic\WooCommerce\Internal\WooPayments\CompatibilityService;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatesDetectionService;
use Automattic\WooCommerce\Internal\WooPayments\CurrencyManager;
use Automattic\WooCommerce\Internal\WooPayments\OnboardingExperiment;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Registry\PaymentMethodDefinitionRegistry;
use Automattic\WooCommerce\Internal\WooPayments\Admin\Admin;
use Automattic\WooCommerce\Internal\WooPayments\Admin\AdminSettings;
use Automattic\WooCommerce\Internal\WooPayments\Admin\AttachRate\AdminNotices;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutAjaxHandler;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutButtonDisplayHandler;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutButtonHandler;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutButtonHelper;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutCurrencyGuard;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutStoreApiExtension;
use Automattic\WooCommerce\Internal\WooPayments\InPersonPayments\InPersonPaymentsReceiptsService;
use Automattic\WooCommerce\Internal\WooPayments\Migrations\RemediateCanceledAuthFees;
use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteCanceledAuthRemediation;
use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteInstantDepositsEligible;
use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteKlarnaAutoEnabled;
use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteQualitativeFeedback;
use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteSetHttpsForCheckout;
use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteSetUpStripeLink;
use Automattic\WooCommerce\Internal\WooPayments\Notes\NoteStripeBillingDeprecation;
use Automattic\WooCommerce\Internal\WooPayments\Notes\RemoteNoteService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\Http;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\AccountsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\AuthorizationsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\CapitalRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\ChargesRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\ConnectionTokensRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\CustomerRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\DepositsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\DisputeReadinessRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\DisputesRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\DocumentsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\EarlyFraudWarningsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\FilesRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\FraudOutcomesRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\OnboardingRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\OrdersRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\PaymentIntentsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\PaymentMethodPromotionsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\ReaderRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\RefundsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\Reports\ReportsAuthorizationsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\Reports\ReportsBalanceRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\Reports\ReportsFeesRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\Reports\ReportsTransactionsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\SettingsOptionRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\SettingsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\SurveyRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\TerminalLocationsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\TimelineRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\TosRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\TransactionsRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\VatRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\WebhookRestController;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\WooPaySessionRestController;
use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\Subscriptions;
use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\SubscriptionsAdminNotices;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayButtonHandler;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayDirectCheckout;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPaySaveUser;
use Exception;
use Jetpack_Options;
use WC_AJAX;
use WC_Data_Store;
use WC_Order;
use WC_Subscriptions_Cart;
use WC_Subscriptions_Product;
use WP_REST_Request;

/**
 * Main class for the WooPayments extension. Its responsibility is to initialize the extension.
 */
class WooPayments {
	/**
	 * Main payment gateway controller instance, created in init function.
	 *
	 * @var Gateway
	 */
	private static $card_gateway;

	/**
	 * Instance of WC_Payments_API_Client, created in init function.
	 *
	 * @var ApiClient
	 */
	private static $api_client;

	/**
	 * Instance of WC_Payments_DB.
	 *
	 * @var Db
	 */
	private static $db_helper;

	/**
	 * Instance of WC_Payments_Account, created in init function.
	 *
	 * @var Account
	 */
	private static $account;

	/**
	 * Instance of WCPay\Onboarding_Experiment, created in init function.
	 *
	 * @var OnboardingExperiment
	 */
	private static $onboarding_experiment;

	/**
	 * Instance of WC_Payments_Session_Service, created in init function.
	 *
	 * @var SessionService
	 */
	private static $session_service;

	/**
	 * Instance of WC_Payments_Redirect_Service, created in init function.
	 *
	 * @var RedirectService
	 */
	private static $redirect_service;

	/**
	 * Instance of WC_Payments_Customer_Service, created in init function.
	 *
	 * @var CustomerService
	 */
	private static $customer_service;

	/**
	 * Instance of WC_Payments_Token_Service, created in init function.
	 *
	 * @var TokenService
	 */
	private static $token_service;

	/**
	 * Instance of WC_Payments_Remote_Note_Service, created in init function.
	 *
	 * @var RemoteNoteService
	 */
	private static $remote_note_service;

	/**
	 * Instance of WC_Payments_Action_Scheduler_Service, created in init function
	 *
	 * @var ActionSchedulerService
	 */
	private static $action_scheduler_service;

	/**
	 * Instance of WC_Payments_Localization_Service, created in init function
	 *
	 * @var LocalizationService
	 */
	private static $localization_service;

	/**
	 * Instance of WC_Payments_Settings_Service, created in init function
	 *
	 * @var SettingsService
	 */
	private static $settings_service;

	/**
	 * Instance of WC_Payments_Dependency_Service, created in init function
	 *
	 * @var DependencyService
	 */
	private static $dependency_service;

	/**
	 * Instance of WC_Payments_Fraud_Service, created in init function
	 *
	 * @var FraudService
	 */
	private static $fraud_service;

	/**
	 * Instance of WC_Payments_In_Person_Payments_Receipts_Service, created in init function
	 *
	 * @var InPersonPaymentsReceiptsService
	 */
	private static $in_person_payments_receipts_service;

	/**
	 * Instance of WC_Payments_Order_Service, created in init function
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\OrderService
	 */
	private static $order_service;

	/**
	 * Instance of WC_Payments_Order_Success_Page, created in init function
	 *
	 * @var OrderSuccessPage
	 */
	private static $order_success_page;

	/**
	 * Instance of WC_Payments_Onboarding_Service, created in init function
	 *
	 * @var OnboardingService
	 */
	private static $onboarding_service;

	/**
	 * Instance of WC_Payments_Apple_Pay_Registration, created in init function
	 *
	 * @var ApplePayRegistration
	 */
	private static $apple_pay_registration;

	/**
	 * Instance of Session_Rate_Limiter to limit failed transactions
	 *
	 * @var SessionRateLimiter
	 */
	private static $failed_transaction_rate_limiter;

	/**
	 * Instance of Database_Cache utils
	 *
	 * @var DatabaseCache
	 */
	private static $database_cache;

	/**
	 * Cache for plugin headers to avoid multiple calls to get_file_data
	 *
	 * @var array
	 */
	private static $plugin_headers = null;

	/**
	 * Instance of WC_Payments_Webhook_Processing_Service to process webhook data.
	 *
	 * @var WebhookProcessingService
	 */
	private static $webhook_processing_service;

	/**
	 * Maps all availabled Stripe payment method IDs to Payment Method instances.
	 *
	 * @var array
	 */
	private static $payment_method_map = [];

	/**
	 * Maps all availabled Stripe payment method IDs to Payment Gateway instances.
	 *
	 * @var array
	 */
	private static $payment_gateway_map = [];

	/**
	 * Instance of WC_Payments_Webhook_Reliability_Service, created in init function
	 *
	 * @var WebhookReliabilityService
	 */
	private static $webhook_reliability_service;

	/**
	 * Holds WCPay's working mode.
	 *
	 * @var Mode
	 */
	private static $mode;

	/**
	 * WooPay Utilities.
	 *
	 * @var WooPayUtilities
	 */
	private static $woopay_util;

	/**
	 * WooPay Tracker.
	 *
	 * @var WooPayTracker
	 */
	private static $woopay_tracker;

	/**
	 * WC Payments Checkout
	 *
	 * @var Checkout
	 */
	private static $wc_payments_checkout;

	/**
	 * WooPay Checkout service
	 *
	 * @var CheckoutService
	 */
	private static $woopay_checkout_service;

	/**
	 * WC Payments Customer Service API
	 *
	 * @var CustomerServiceApi
	 */
	private static $customer_service_api;

	/**
	 * Duplicate payment prevention service.
	 *
	 * @var DuplicatePaymentPreventionService
	 */
	private static $duplicate_payment_prevention_service;

	/**
	 * Instance of WC_Payments_PM_Promotions_Service, created in init function.
	 *
	 * @var PaymentMethodPromotionsService
	 */
	private static $pm_promotions_service;

	/**
	 * Instance of WC_Payments_Express_Checkout_Button_Helper, created in init function.
	 *
	 * @var ExpressCheckoutButtonHelper
	 */
	private static $express_checkout_helper;

	/**
	 * Instance of Compatibility_Service, created in init function
	 *
	 * @var CompatibilityService
	 */
	private static $compatibility_service;

	/**
	 * Instance of Duplicates_Detection_Service, created in init function
	 *
	 * @var DuplicatesDetectionService
	 */
	private static $duplicates_detection_service;

	/**
	 * Instance of WC_Payments_Currency_Manager, created in init function
	 *
	 * @var CurrencyManager
	 */
	private static $currency_manager;

	/**
	 * Instance of WC_Payments_Payment_Method_Service, created in init function
	 *
	 * @var PaymentMethodService
	 */
	private static $payment_method_service;

	/**
	 * Instance of WC_Payments_Remediate_Canceled_Auth_Fees, created in init function
	 *
	 * @var RemediateCanceledAuthFees
	 */
	private static $fee_remediation;

	/**
	 * Entry point to the initialization logic.
	 */
	public static function init() {
		self::init_services();

		// These two start even when the rest stops early, for example because WooCommerce is too old.
		// WooPay_Session needs to start as soon as possible. Check https://github.com/Automattic/woocommerce-payments/issues/4759.
		WooPaySession::init();
		// The other only acts on product-page express checkout requests: Store API calls with its session nonce header, and its marked receipt URL.
		( new PaymentRequestSession() )->init();
	}

	/**
	 * Starts everything that needs WooCommerce, if its version and the environment allow it.
	 */
	private static function init_services() {
		static $is_initialized = false;

		// in TeamCity tests, there might be multiple instances of WC_Payments initialized.
		// This prevents the hooks from being registered multiple times, which can cause issues.
		if ( $is_initialized ) {
			return;
		}
		$is_initialized = true;

		// The version WooPayments reports: to people, in telemetry, and in the URLs of its assets.
		if ( ! defined( 'WCPAY_VERSION_NUMBER' ) ) {
			define( 'WCPAY_VERSION_NUMBER', self::get_plugin_headers()['Version'] );
		}

		self::$mode = new Mode();

		self::$database_cache = new DatabaseCache();
		self::$database_cache->init_hooks();

		self::$dependency_service = new DependencyService();
		self::$dependency_service->init_hooks();

		if ( false === self::$dependency_service->has_valid_dependencies() ) {
			return;
		}

		add_action( 'admin_init', [ 'WC_Payments', 'add_woo_admin_notes' ] );
		add_action( 'init', [ 'WC_Payments', 'install_actions' ] );

		// Invalidate styles cache and recompute WooPay appearance when theme or styles change.
		add_action( 'after_switch_theme', [ 'WC_Payments_Styles_Cache', 'handle_theme_change' ] );
		add_action( 'save_post_wp_global_styles', [ 'WC_Payments_Styles_Cache', 'handle_theme_change' ] );
		add_action( 'customize_save_after', [ 'WC_Payments_Styles_Cache', 'handle_theme_change' ] );
		add_action( 'save_post_wp_template_part', [ 'WC_Payments_Styles_Cache', 'handle_theme_change' ] );
		add_action( 'save_post_wp_template', [ 'WC_Payments_Styles_Cache', 'handle_theme_change' ] );

		add_action( 'woocommerce_blocks_payment_method_type_registration', [ 'WC_Payments', 'register_checkout_gateway' ] );
		add_action( 'enqueue_block_editor_assets', [ 'WC_Payments', 'disable_express_checkout_in_block_editor' ], 1 );

		self::$db_helper = new Db();

		self::$api_client = self::create_api_client();

		include_once __DIR__ . '/../../../includes/woopayments/fraud-prevention/wc-payments-fraud-risk-tools.php';
		include_once __DIR__ . '/../../../includes/woopayments/compat/multi-currency/wc-payments-multi-currency.php';

		wcpay_get_container()->get( \Automattic\WooCommerce\Internal\WooPayments\Logging\LoggerContext::class )->init_hooks();

		self::$woopay_checkout_service = new CheckoutService();
		self::$woopay_checkout_service->init();

		// // Load woopay save user section if feature is enabled.
		add_action( 'woocommerce_cart_loaded_from_session', [ 'WC_Payments', 'init_woopay' ] );

		// Init the email template for In Person payment receipt email. We need to do it before passing the mailer to the service.
		add_filter( 'woocommerce_email_classes', [ 'WC_Payments', 'add_ipp_emails' ], 10 );

		self::$order_service                        = new \Automattic\WooCommerce\Internal\WooPayments\OrderService( self::$api_client );
		self::$compatibility_service                = new CompatibilityService( self::$api_client );
		self::$action_scheduler_service             = new ActionSchedulerService( self::$api_client, self::$order_service, self::$compatibility_service );
		self::$session_service                      = new SessionService( self::$api_client );
		self::$redirect_service                     = new RedirectService( self::$api_client );
		self::$onboarding_service                   = new OnboardingService( self::$api_client, self::$database_cache, self::$session_service );
		self::$account                              = new Account( self::$api_client, self::$database_cache, self::$action_scheduler_service, self::$onboarding_service, self::$redirect_service );
		self::$onboarding_experiment                = new OnboardingExperiment();
		self::$customer_service                     = new CustomerService( self::$api_client, self::$account, self::$session_service, self::$order_service );
		self::$token_service                        = new TokenService( self::$api_client, self::$customer_service );
		self::$remote_note_service                  = new RemoteNoteService( WC_Data_Store::load( 'admin-note' ) );
		self::$fraud_service                        = new FraudService( self::$api_client, self::$customer_service, self::$account, self::$session_service, self::$database_cache );
		self::$in_person_payments_receipts_service  = new InPersonPaymentsReceiptsService();
		self::$localization_service                 = new LocalizationService();
		self::$settings_service                     = new SettingsService();
		self::$failed_transaction_rate_limiter      = new SessionRateLimiter( SessionRateLimiter::SESSION_KEY_DECLINED_CARD_REGISTRY, 5, 10 * MINUTE_IN_SECONDS );
		self::$order_success_page                   = new OrderSuccessPage();
		self::$woopay_util                          = new WooPayUtilities();
		self::$woopay_tracker                       = new WooPayTracker( self::get_wc_payments_http() );
		self::$pm_promotions_service                = new PaymentMethodPromotionsService( null, self::$account );
		self::$duplicate_payment_prevention_service = new DuplicatePaymentPreventionService();
		self::$duplicates_detection_service         = new DuplicatesDetectionService();
		self::$fee_remediation                      = new RemediateCanceledAuthFees();

		( new WooPayScheduler( self::$api_client ) )->init();

		// Initialise hooks.
		self::$session_service->init_hooks();
		self::$woopay_tracker->init_hooks();
		self::$order_service->init_hooks();
		self::$order_success_page->init_hooks();
		self::$action_scheduler_service->init_hooks();
		self::$account->init_hooks();
		self::$fraud_service->init_hooks();
		self::$onboarding_service->init_hooks();
		self::$pm_promotions_service->init_hooks();
		self::$compatibility_service->init_hooks();
		self::$customer_service->init_hooks();
		self::$token_service->init_hooks();
		self::$fee_remediation->init();

		$payment_methods = [];

		$registry = PaymentMethodDefinitionRegistry::instance();
		$registry->init();

		$payment_method_definitions = $registry->get_all_payment_method_definitions();

		foreach ( $payment_method_definitions as $definition_class ) {
			$payment_method                               = new UpePaymentMethod( self::$token_service, $definition_class );
			$payment_methods[ $payment_method->get_id() ] = $payment_method;
		}

		// Build the card gateway first so that WC_Payments::get_gateway() is available
		// during construction of the other gateways (e.g. for settings checks).
		$card_payment_method                                        = $payment_methods[ \Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\CardDefinition::get_id() ];
		self::$payment_method_map[ $card_payment_method->get_id() ] = $card_payment_method;
		self::$card_gateway = new Gateway( self::$api_client, self::$account, self::$customer_service, self::$token_service, self::$action_scheduler_service, $card_payment_method, $payment_methods, self::$order_service, self::$duplicate_payment_prevention_service, self::$localization_service, self::$fraud_service, self::$duplicates_detection_service, self::$failed_transaction_rate_limiter );
		self::$payment_gateway_map[ $card_payment_method->get_id() ] = self::$card_gateway;

		foreach ( $payment_methods as $payment_method ) {
			if ( 'card' === $payment_method->get_id() ) {
				continue;
			}

			self::$payment_method_map[ $payment_method->get_id() ] = $payment_method;

			$split_gateway = new Gateway( self::$api_client, self::$account, self::$customer_service, self::$token_service, self::$action_scheduler_service, $payment_method, $payment_methods, self::$order_service, self::$duplicate_payment_prevention_service, self::$localization_service, self::$fraud_service, self::$duplicates_detection_service, self::$failed_transaction_rate_limiter );

			$split_gateway->init_hooks();

			self::$payment_gateway_map[ $payment_method->get_id() ] = $split_gateway;
		}

		self::$wc_payments_checkout = new Checkout( self::get_gateway(), self::$woopay_util, self::$account, self::$customer_service, self::$fraud_service );

		self::$card_gateway->init_hooks();
		self::$wc_payments_checkout->init_hooks();

		// Inert handler for residual jobs claimed before the retirement cleanup.
		add_action( 'wcpay_post_kyc_activation_email_send', '__return_null' );

		self::$webhook_processing_service  = new WebhookProcessingService( self::$api_client, self::$db_helper, self::$account, self::$remote_note_service, self::$order_service, self::$in_person_payments_receipts_service, self::get_gateway(), self::$database_cache, self::$onboarding_service, self::$token_service );
		self::$webhook_reliability_service = new WebhookReliabilityService( self::$api_client, self::$action_scheduler_service, self::$webhook_processing_service );
		self::$webhook_reliability_service->init_hooks();

		self::$customer_service_api = new CustomerServiceApi( self::$customer_service, self::$token_service );

		self::$currency_manager = new CurrencyManager( self::get_gateway() );
		self::$currency_manager->init_hooks();

		// Only register hooks of the new `src` service with the same feature of Duplicate_Payment_Prevention_Service.
		// To avoid register the same hooks twice.
		wcpay_get_container()->get( \Automattic\WooCommerce\Internal\WooPayments\Service\DuplicatePaymentPreventionService::class )->init_hooks();

		wcpay_get_container()->get( \Automattic\WooCommerce\Internal\WooPayments\Service\PaymentMethodCapabilityRequestService::class )->init_hooks();

		wcpay_get_container()->get( \Automattic\WooCommerce\Internal\WooPayments\Service\AdminRedirectService::class )->init_hooks();
		wcpay_get_container()->get( \Automattic\WooCommerce\Internal\WooPayments\Service\SettingsScreenService::class )->init_hooks();
		( new \Automattic\WooCommerce\Internal\WooPayments\VatRedirectService() )->init_hooks();

		wcpay_get_container()->get( \Automattic\WooCommerce\Internal\WooPayments\Service\KlarnaAutoEnablementService::class )->init_hooks();

		self::$apple_pay_registration = new ApplePayRegistration( self::$api_client, self::$account, self::get_gateway() );
		self::$apple_pay_registration->init_hooks();

		$express_checkout_helper = new ExpressCheckoutButtonHelper( self::get_gateway(), self::$account );
		self::set_express_checkout_helper( $express_checkout_helper );

		self::$payment_method_service = new PaymentMethodService( self::$api_client, self::$order_service );
		self::$payment_method_service->init_hooks();

		// Delay registering hooks that could end up in a fatal error due to expired account cache.
		// The `woocommerce_payments_account_refreshed` action will result in a fatal error if it's fired before the `$wp_rewrite` is defined.
		// See #8942 for more details.
		add_action(
			'setup_theme',
			function () {
				add_action( 'woocommerce_payments_account_refreshed', [ 'WCPay\\WooPay\\WooPay_Order_Status_Sync', 'remove_webhook' ] );

				self::maybe_register_woopay_hooks();
				self::maybe_init_woopay_direct_checkout();
				self::maybe_enqueue_woopay_common_config_script( Features::is_woopay_direct_checkout_enabled() );
			}
		);

		// Initialize express checkout buttons at 'init' priority 15 (after Multi-Currency determines the
		// customer's selected currency at priorities 11-12). This ensures can_use_amazon_pay() checks
		// availability against the correct presentment currency, not the store's default currency.
		add_action( 'init', [ 'WC_Payments', 'maybe_display_express_checkout_buttons' ], 15 );

		// Surfaces the currency-filtered ECE method list on the cart response
		// so the JS can re-evaluate paymentMethodTypes after currency resolves.
		// `woocommerce_blocks_loaded` fires on plugins_loaded@10 (via
		// `woocommerce_loaded`), before this method runs at plugins_loaded@11,
		// so register immediately when it has already fired.
		if ( did_action( 'woocommerce_blocks_loaded' ) ) {
			self::register_express_checkout_store_api_extension();
		} else {
			add_action(
				'woocommerce_blocks_loaded',
				[ 'WC_Payments', 'register_express_checkout_store_api_extension' ]
			);
		}

		// Rejects order placement if the cart's currency drifted away from
		// the one the Element booted with — e.g. a multi-currency plugin
		// flipped the cart on shipping address change inside the wallet sheet.
		ExpressCheckoutCurrencyGuard::register();

		if ( self::get_gateway()->is_enabled() ) {
			// Insert the Stripe Payment Messaging Element only if there is at least one BNPL method enabled.
			// This checks selected methods, not active ones: capability statuses need account data, and
			// loading that on every request just to add hooks isn't worth it. Each handler asks
			// WC_Payments_Utils::get_active_bnpl_payment_method_ids() when it runs instead.
			$enabled_bnpl_payment_methods = array_intersect(
				PaymentMethod::BNPL_PAYMENT_METHODS,
				self::get_gateway()->get_upe_enabled_payment_method_ids()
			);
			if ( [] !== $enabled_bnpl_payment_methods ) {
				add_action( 'woocommerce_single_product_summary', [ 'WC_Payments', 'load_stripe_bnpl_site_messaging' ], 10 );
				add_action( 'woocommerce_proceed_to_checkout', [ 'WC_Payments', 'load_stripe_bnpl_site_messaging' ], 5 );
				add_action( 'woocommerce_blocks_enqueue_cart_block_scripts_after', [ 'WC_Payments', 'load_stripe_bnpl_site_messaging' ] );
				add_action( 'wc_ajax_wcpay_get_cart_total', [ 'WC_Payments', 'ajax_get_cart_total' ] );
				add_action( 'wc_ajax_wcpay_check_bnpl_availability', [ 'WC_Payments', 'ajax_check_bnpl_availability' ] );
			}
		}

		add_filter( 'woocommerce_payment_gateways', [ 'WC_Payments', 'register_gateway' ] );
		add_filter( 'option_woocommerce_gateway_order', [ 'WC_Payments', 'order_woopayments_gateways' ], 2 );
		add_filter( 'default_option_woocommerce_gateway_order', [ 'WC_Payments', 'order_woopayments_gateways' ], 3 );
		add_filter( 'woocommerce_admin_get_user_data_fields', [ 'WC_Payments', 'add_user_data_fields' ] );
		add_filter( 'woocommerce_printable_order_receipt_css', [ 'WC_Payments', 'fit_card_brand_icon_for_printable_order_receipt' ], 10, 2 );

		add_filter( 'woocommerce_address_providers', [ 'WC_Payments', 'add_address_provider' ] );
		// Add note query support for source.
		add_filter( 'woocommerce_rest_notes_object_query', [ 'WC_Payments', 'possibly_add_source_to_notes_query' ], 10, 2 );
		add_filter( 'woocommerce_note_where_clauses', [ 'WC_Payments', 'possibly_add_note_source_where_clause' ], 10, 2 );

		// Priority 5 so we can manipulate the registered gateways before they are shown.
		add_action( 'woocommerce_admin_field_payment_gateways', [ 'WC_Payments', 'hide_gateways_on_settings_page' ], 5 );

		add_action( 'woocommerce_woocommerce_payments_updated', [ new AllowedPaymentRequestButtonTypesUpdate( self::get_gateway() ), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\AllowedPaymentRequestButtonSizesUpdate( self::get_gateway() ), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\AdditionalPaymentMethodsAdminNotesRemoval(), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\QualitativeFeedbackAdminNoteRemoval(), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\LinkWooPayMutualExclusionHandler( self::get_gateway() ), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\LinkWooPayMutualExclusionCleanup( self::get_gateway(), self::get_payment_gateway_map() ), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\GatewaySettingsSync( self::get_gateway(), self::get_payment_gateway_map() ), 'maybe_sync' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ '\WCPay\Migrations\Delete_Active_WooPay_Webhook', 'maybe_delete' ] );
		/**
		 * The version is the release that should run the cleanup, not the one that deprecated the method. A
		 * cleanup only fires on stores upgrading from below it, so bump it whenever stores need it again.
		 *
		 * @see WOOPMNT-6277.
		 */
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\PaymentMethodDeprecationSettingsUpdate( self::get_gateway(), self::get_payment_gateway_map(), 'giropay', '11.0.0' ), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\PaymentMethodDeprecationSettingsUpdate( self::get_gateway(), self::get_payment_gateway_map(), 'sofort', '11.1.0' ), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\EraseBnplAnnouncementMeta(), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\EraseDeprecatedFlagsAndOptions(), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\ManualCapturePaymentMethodSettingsUpdate( self::get_gateway(), self::get_payment_gateway_map() ), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\MigratePaymentRequestToExpressCheckoutEnabled(), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\MigrateExpressCheckoutLocations(), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\AddAmazonPayToExpressCheckoutLocations(), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\DeleteAppearanceTransients(), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\MultiCurrencyCacheAutodetectExistingInstall(), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\RetirePostKycActivationEmails(), 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ new \Automattic\WooCommerce\Internal\WooPayments\Migrations\InvalidateCachedShippingRates(), 'maybe_migrate' ] );
		$amazon_pay_fee_repair = new \Automattic\WooCommerce\Internal\WooPayments\Migrations\RepairAmazonPayZeroTransactionFees( self::$account );
		$amazon_pay_fee_repair->init();
		add_action( 'woocommerce_woocommerce_payments_updated', [ $amazon_pay_fee_repair, 'maybe_migrate' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ 'WC_Payments_Styles_Cache', 'handle_theme_change' ] );

		ExplicitPriceFormatter::init();

		AbilitiesRegistrar::init();

		// Notice classes are loaded on every request because their order-completion
		// invalidation hooks must fire on storefront checkout and REST webhooks
		// (both non-admin contexts). Admin-only hooks are registered separately
		// further below, gated on is_admin() && manage_woocommerce.
		$admin_notices = new AdminNotices( self::get_gateway(), self::$account );
		$admin_notices->init_global_hooks();

		if ( is_admin() && current_user_can( 'manage_woocommerce' ) ) {
			$admin = new Admin(
				self::$api_client,
				self::get_gateway(),
				self::$account,
				self::$onboarding_service,
				self::$order_service,
				self::$pm_promotions_service,
				self::$fraud_service,
				self::$database_cache
			);
			$admin->init_hooks();

			$admin_settings = new AdminSettings( self::get_gateway(), self::get_account_service() );
			$admin_settings->init_hooks();

			$admin_notices->init_hooks();

			// Use tracks loader only in admin screens because it relies on WC_Tracks loaded by WC_Admin.
			include_once WCPAY_ABSPATH . 'includes/woopayments/admin/tracks/tracks-loader.php';

			$wcpay_status = new Status( self::get_gateway(), self::get_wc_payments_http(), self::get_account_service(), self::$database_cache );
			$wcpay_status->init_hooks();

			$wcpay_order_frt_meta_box = new \Automattic\WooCommerce\Internal\WooPayments\FraudPrevention\OrderFraudAndRiskMetaBox( self::$order_service );
			$wcpay_order_frt_meta_box->init_hooks();

			// Initialize Stripe Billing deprecation notices.
			$wcpay_subscriptions_admin_notices = new SubscriptionsAdminNotices();
			$wcpay_subscriptions_admin_notices->init_hooks();
		}

		// Load Stripe Billing subscription integration.
		Subscriptions::init( self::$api_client, self::$customer_service, self::$order_service, self::$account, self::$token_service );

		// Add hook to remove Stripe Billing deprecation note when WooCommerce Subscriptions is installed.
		add_action( 'activated_plugin', [ 'WC_Payments', 'maybe_remove_stripe_billing_deprecation_note' ], 10, 1 );

		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '7.9.0', '<' ) ) {
			add_action( 'woocommerce_onboarding_profile_data_updated', 'WC_Payments_Features::maybe_enable_wcpay_subscriptions_after_onboarding', 10, 2 );
		}

		add_action( 'woocommerce_woocommerce_payments_updated', [ 'WC_Payments', 'maybe_disable_wcpay_subscriptions_on_update' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ 'WC_Payments', 'maybe_update_stripe_billing_deprecation_note' ] );

		add_action( 'rest_api_init', [ 'WC_Payments', 'init_rest_api' ] );
		add_action( 'woocommerce_woocommerce_payments_updated', [ 'WC_Payments', 'set_plugin_activation_timestamp' ] );

		add_action( 'admin_enqueue_scripts', [ 'WC_Payments', 'enqueue_dev_runtime_scripts' ] );

		add_action( 'admin_enqueue_scripts', [ 'WC_Payments', 'enqueue_assets_script' ] );
		add_action( 'wp_enqueue_scripts', [ 'WC_Payments', 'enqueue_assets_script' ] );
		add_action( 'wp_enqueue_scripts', [ 'WC_Payments', 'enqueue_cart_scripts' ] );

		self::$duplicate_payment_prevention_service->init( self::$card_gateway, self::$order_service );

		wcpay_get_container()->get( \Automattic\WooCommerce\Internal\WooPayments\PluginManagement\TranslationsLoader::class )->init_hooks();
	}

	/**
	 * Returns the gateway's working mode.
	 *
	 * @return Mode
	 */
	public static function mode() {
		return self::$mode;
	}

	/**
	 * Adds IPP Email template to WooCommerce emails.
	 *
	 * @param array $email_classes the email classes.
	 * @return array
	 */
	public static function add_ipp_emails( array $email_classes ): array {
		$email_classes['WC_Payments_Email_IPP_Receipt'] = include __DIR__ . '/../../../includes/woopayments/emails/class-wc-payments-email-ipp-receipt.php';
		return $email_classes;
	}

	/**
	 * Prints the given message in an "admin notice" wrapper with "error" class.
	 *
	 * @param string $message Message to print. Can contain HTML.
	 */
	public static function display_admin_error( $message ) {
		self::display_admin_notice( $message, 'notice-error' );
	}

	/**
	 * Prints the given message in an "admin notice" wrapper with provided classes.
	 *
	 * @param string $message Message to print. Can contain HTML.
	 * @param string $classes Space separated list of classes to be applied to notice element.
	 */
	public static function display_admin_notice( $message, $classes ) {
		?>
		<div class="notice wcpay-notice <?php echo esc_attr( $classes ); ?>">
			<p><b>WooPayments</b></p>
			<p><?php echo $message; // PHPCS:Ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></p>
		</div>
		<?php
	}

	/**
	 * Get plugin headers and cache the result to avoid reopening the file.
	 * First call should execute get_file_data and fetch headers from plugin details comment.
	 * Subsequent calls return the value stored in the variable $plugin_headers.
	 *
	 * @return array Array with plugin headers
	 */
	public static function get_plugin_headers() {
		if ( null === self::$plugin_headers ) {
			self::$plugin_headers = get_file_data(
				WCPAY_PLUGIN_FILE,
				[
					// Mirrors the functionality on WooCommerce core: https://github.com/woocommerce/woocommerce/blob/ff2eadeccec64aa76abd02c931bf607dd819bbf0/includes/wc-core-functions.php#L1916 .
					'WCRequires' => 'WC requires at least',

					'RequiresWP' => 'Requires at least',
					'Version'    => 'Version',
				]
			);
		}
		return self::$plugin_headers;
	}

	/**
	 * Returns the WooPayments version this code is at, for upgrades and for requests to servers: both compare it with
	 * release versions.
	 *
	 * It can carry a suffix, such as `11.3.0-test-1`, so compare it with `version_compare()`.
	 *
	 * @return string
	 */
	public static function get_code_version(): string {
		return self::get_plugin_headers()['Version'];
	}

	/**
	 * Adds the WooPayments' gateway class to the list of installed payment gateways.
	 *
	 * @param array $gateways Existing list of gateway classes that will be available for the merchant to configure.
	 * @return array The list of payment gateways that will be available, including WooPayments' Gateway class.
	 */
	public static function register_gateway( $gateways ) {
		$payment_methods = array_keys( self::get_payment_method_map() );

		$gateways[] = self::$card_gateway;
		foreach ( $payment_methods as $payment_method_id ) {
			if ( 'card' === $payment_method_id || 'link' === $payment_method_id ) {
				continue;
			}

			$gateways[] = self::get_payment_gateway_by_id( $payment_method_id );
		}

		return $gateways;
	}

	/**
	 * Fits WCPay card brand artwork in WooCommerce Core printable receipts.
	 *
	 * Core receipt card icons are rendered as CSS background images. Wide network marks such as eftpos
	 * and Cartes Bancaires need contain sizing so they are visible in the remote receipts used by mobile.
	 *
	 * @param string   $css   Printable receipt CSS.
	 * @param WC_Order $order Order instance.
	 * @return string
	 */
	public static function fit_card_brand_icon_for_printable_order_receipt( string $css, $order ): string {
		if ( ! $order instanceof WC_Order || Gateway::GATEWAY_ID !== $order->get_payment_method() ) {
			return $css;
		}

		return $css . "\n.card-icon {\n\tbackground-position: center;\n\tbackground-size: contain;\n}\n";
	}

	/**
	 * Add the WooCommerce Payments address autocomplete provider, but only if a WCPay gateway is enabled.
	 *
	 * @param array $providers The address providers.
	 * @return array The address providers.
	 */
	public static function add_address_provider( $providers ) {
		// Only enable address provider integration if a WCPay gateway is enabled.
		if ( ! self::get_gateway()->is_enabled() ) {
			return $providers;
		}

		// Don't offer address autocomplete if the account is rejected or suspended (under review).
		if ( self::$account->is_account_rejected() || self::$account->is_account_under_review() ) {
			return $providers;
		}

		if ( ! class_exists( 'Automattic\WooCommerce\Internal\AddressProvider\AbstractAutomatticAddressProvider' ) ) {
			return $providers;
		}

		$providers[] = new AddressProvider( self::$api_client, self::$account, self::$database_cache );

		return $providers;
	}

	/**
	 * Called on Payments setting page.
	 *
	 * Remove all WCPay gateways except CC one.
	 */
	public static function hide_gateways_on_settings_page() {
		$default_gateway = self::get_gateway();
		foreach ( WC()->payment_gateways()->payment_gateways as $index => $payment_gateway ) {
			if ( $payment_gateway instanceof Gateway && $payment_gateway !== $default_gateway ) {
				unset( WC()->payment_gateways()->payment_gateways[ $index ] );
			}
		}
	}

	/**
	 * Sets WooPayments gateways at the beginning if not already in the ordering.
	 * Sets WooPayments gateways after the main gateway if already in the ordering.
	 *
	 * @param array $ordering Existing ordering of the payment gateways.
	 *
	 * @return array Modified ordering.
	 */
	public static function order_woopayments_gateways( $ordering ) {
		try {
			$ordering = (array) $ordering;

			$woopayments_payment_methods = array_flip( self::get_woopayments_gateway_ids() );
			$main_gateway_id             = self::get_gateway()->id;
			$main_gateway_position       = $ordering[ $main_gateway_id ] ?? null;

			$before = [];
			$after  = [];

			foreach ( $ordering as $gateway_id => $position ) {
				if ( null === $main_gateway_position || $position < $main_gateway_position ) {
					$before[ $gateway_id ] = null; // `null` for now, the position will be set later.
				} elseif ( $position > $main_gateway_position && ! isset( $woopayments_payment_methods[ $gateway_id ] ) ) {
					$after[ $gateway_id ] = null; // `null` for now, the position will be set later.
				}
			}

			if ( null === $main_gateway_position ) {
				$new_ordering = array_merge( $woopayments_payment_methods, $before, $after );
			} else {
				$new_ordering = array_merge( $before, $woopayments_payment_methods, $after );
			}

			$index = 0;
			foreach ( array_keys( $new_ordering ) as $gateway_id ) {
				$new_ordering[ $gateway_id ] = $index++;
			}

			return $new_ordering;
		} catch ( Exception $e ) {
			Utils::log_to_wc( 'Failed to order gateways: ' . $e->getMessage(), 'warning' );
			return $ordering;
		}
	}

	/**
	 * Define fields for storing user preferences in the wp_usermeta table.
	 *
	 * Includes fields for inbox notifications and table column visibility.
	 *
	 * @param array $user_data_fields User data fields.
	 * @return array
	 */
	public static function add_user_data_fields( $user_data_fields ) {
		return array_merge(
			$user_data_fields,
			[
				// Column visibility preferences.
				'wc_payments_transactions_hidden_columns',
				'wc_payments_transactions_blocked_hidden_columns',
				'wc_payments_transactions_risk_review_hidden_columns',
				'wc_payments_transactions_uncaptured_hidden_columns',
				'wc_payments_payouts_hidden_columns',
				'wc_payments_disputes_hidden_columns',
				'wc_payments_documents_hidden_columns',
				'wc_payments_capital_loans_hidden_columns',
				// Reports DataViews per-tab persisted view. Expected shape:
				// { fields: string[], perPage?: number, layout?: object }.
				// Stored verbatim via WC Admin's user-data-fields filter, so
				// any future PHP-side consumer MUST validate this shape
				// before trusting it (it is user-writable JSON).
				'wc_payments_reports_fees_view',

				// Reports feedback user preferences.
				'wc_payments_reports_feedback_dismissed',
			]
		);
	}

	/**
	 * By default, new payment gateways are put at the bottom of the list on the admin "Payments" settings screen.
	 * For visibility, we want WooPayments to be at the top of the list.
	 * NOTE: this can be removed after WC version 5.6, when the api supports the use of source.
	 * https://github.com/woocommerce/woocommerce-admin/pull/6979
	 *
	 * @param array           $args Existing ordering of the payment gateways.
	 * @param WP_REST_Request $request Full details about the request.
	 *
	 * @return array Modified ordering.
	 */
	public static function possibly_add_source_to_notes_query( $args, $request ) {
		if ( isset( $request['source'] ) && ! isset( $args['source'] ) ) {
			return array_merge(
				$args,
				[
					'source' => wp_parse_list( $request['source'] ),
				]
			);
		}
		return $args;
	}

	/**
	 * Adds source where clause to note query.
	 * NOTE: this can be removed after WC version 5.6, when the api supports the use of source.
	 * https://github.com/woocommerce/woocommerce-admin/pull/6979
	 *
	 * @param string $where_clauses Existing ordering of the payment gateways.
	 * @param array  $args Full details about the request.
	 *
	 * @return string Modified where clause.
	 */
	public static function possibly_add_note_source_where_clause( $where_clauses, $args ) {
		if ( ! empty( $args['source'] ) && false === strpos( $where_clauses, 'AND source IN' ) ) {
			$where_source_array = [];
			foreach ( $args['source'] as $args_type ) {
				$args_type            = trim( $args_type );
				$where_source_array[] = "'" . esc_sql( $args_type ) . "'";
			}
			$escaped_where_source = implode( ',', $where_source_array );
			$where_clauses       .= " AND source IN ($escaped_where_source)";
		}
		return $where_clauses;
	}

	/**
	 * Create the API client.
	 *
	 * @return ApiClient
	 */
	public static function create_api_client() {
		$http_class = self::get_wc_payments_http();

		/**
		 * Allows replacing the API client class used for WooPayments API requests.
		 *
		 * @since 2.5.0
		 *
		 * @param string $api_client_class The fully-qualified API client class name. Must extend WC_Payments_API_Client.
		 */
		$api_client_class = apply_filters( 'wc_payments_api_client', ApiClient::class );
		if ( ! class_exists( $api_client_class ) || ! is_subclass_of( $api_client_class, 'Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient' ) ) {
			$api_client_class = ApiClient::class;
		}

		return new $api_client_class(
			'WooCommerce Payments/' . self::get_code_version(),
			$http_class,
			self::$db_helper
		);
	}

	/**
	 * Initialize the REST API controllers.
	 */
	public static function init_rest_api() {
		// Catch fatals from controller constructor signature changes when old and new code mix
		// during a manual plugin update. Routes must otherwise always register: internal REST
		// requests dispatched with an admin screen set (e.g. WooCommerce core fetching
		// /wc/v3/payments/onboarding/fields on every admin page) 404 without them.
		try {
			self::register_rest_controllers();
		} catch ( \Throwable $e ) {
			\Automattic\WooCommerce\Internal\WooPayments\Logger::exception( 'Failed to register REST controllers.', $e );
		}
	}

	/**
	 * Gets the file modified time as a cache buster if we're in dev mode, or the plugin version otherwise.
	 *
	 * @param string $file Local path to the file.
	 * @return string The cache buster value to use for the given file.
	 */
	public static function get_file_version( $file ): string {
		$path = AssetLocator::get_path( $file );
		if ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG && file_exists( $path ) ) {
			return (string) filemtime( $path );
		}
		return WCPAY_VERSION_NUMBER;
	}

	/**
	 * Returns the WooPay_Tracker instance
	 *
	 * @return WooPayTracker instance
	 */
	public static function woopay_tracker(): WooPayTracker {
		return self::$woopay_tracker;
	}

	/**
	 * Load script with all required dependencies.
	 *
	 * @param string $handler Script handler.
	 * @param string $script Script name.
	 * @param array  $dependencies Additional dependencies.
	 *
	 * @return void
	 */
	public static function register_script_with_dependencies( string $handler, string $script, array $dependencies = [] ) {
		$script_file                  = $script . '.js';
		$script_src_url               = AssetLocator::get_url( $script_file );
		$script_asset_path            = AssetLocator::get_path( $script . '.asset.php' );
		$script_asset                 = file_exists( $script_asset_path ) ? require $script_asset_path : [ 'dependencies' => [] ]; // nosemgrep: audit.php.lang.security.file.inclusion-arg -- server generated path is used.
		$script_asset['dependencies'] = array_merge( $script_asset['dependencies'], $dependencies, Utils::get_bundle_polyfill_dependencies() );
		$registered                   = wp_register_script(
			$handler,
			$script_src_url,
			$script_asset['dependencies'],
			self::get_file_version( $script_file ),
			true
		);

		// Only bundles that import @wordpress/i18n declare wp-i18n, and setting translations on any other bundle
		// would add wp-i18n to its dependencies. Only set translations when this call registered the handle, so a
		// handle another plugin registered first keeps its own dependencies and text domain.
		if ( $registered && in_array( 'wp-i18n', $script_asset['dependencies'], true ) ) {
			wp_set_script_translations( $handler, 'woocommerce' );
		}
	}

	/**
	 * Returns payment method instance by Stripe ID.
	 *
	 * @param string $payment_method_id Stripe payment method type ID.
	 * @return false|UpePaymentMethod Matching Payment Method instance.
	 */
	public static function get_payment_method_by_id( $payment_method_id ) {
		if ( ! isset( self::$payment_method_map[ $payment_method_id ] ) ) {
			return false;
		}
		return self::$payment_method_map[ $payment_method_id ];
	}

	/**
	 * Returns payment gateway instance by Stripe ID.
	 *
	 * @param string $payment_method_id Stripe payment method type ID.
	 * @return false|Gateway Matching Payment Gateway instance.
	 */
	public static function get_payment_gateway_by_id( $payment_method_id ) {
		if ( ! isset( self::$payment_gateway_map[ $payment_method_id ] ) ) {
			return false;
		}
		return self::$payment_gateway_map[ $payment_method_id ];
	}

	/**
	 * Returns the WooPayments gateway IDs.
	 *
	 * @return array
	 */
	public static function get_woopayments_gateway_ids() {
		$wcpay_gateway_ids = [];
		foreach ( self::get_payment_gateway_map() as $gateway ) {
			$wcpay_gateway_ids[] = $gateway->id;
		}
		return $wcpay_gateway_ids;
	}

	/**
	 * Returns Payment Method map.
	 *
	 * @return array
	 */
	public static function get_payment_method_map() {
		return self::$payment_method_map;
	}

	/**
	 * Returns Payment Gateway map.
	 *
	 * @return array
	 */
	public static function get_payment_gateway_map() {
		return self::$payment_gateway_map;
	}

	/**
	 * Returns the WC_Payment_Gateway_WCPay instance
	 *
	 * @return Gateway gateway instance
	 */
	public static function get_gateway() {
		return self::$card_gateway;
	}

	/**
	 * Returns the WC_Payments_Checkout instance
	 *
	 * @return Checkout gateway instance
	 */
	public static function get_wc_payments_checkout() {
		return self::$wc_payments_checkout;
	}

	/**
	 * Returns the WC_Payments_Express_Checkout_Button_Helper instance.
	 *
	 * @return ExpressCheckoutButtonHelper instance.
	 */
	public static function get_express_checkout_helper() {
		return self::$express_checkout_helper;
	}

	/**
	 * Returns the Database_Cache instance.
	 *
	 * @return DatabaseCache Database_Cache instance.
	 */
	public static function get_database_cache(): DatabaseCache {
		return self::$database_cache;
	}

	/**
	 * Sets the Database_Cache instance.
	 *
	 * @param DatabaseCache $database_cache The cache instance.
	 */
	public static function set_database_cache( DatabaseCache $database_cache ) {
		self::$database_cache = $database_cache;
	}

	/**
	 * Sets the card gateway instance.
	 *
	 * @param Gateway $gateway The card gateway instance.
	 */
	public static function set_gateway( $gateway ) {
		self::$card_gateway = $gateway;
	}

	/**
	 * Sets the express checkout helper instance.
	 *
	 * @param ExpressCheckoutButtonHelper $express_checkout_helper The express checkout helper instance.
	 */
	public static function set_express_checkout_helper( $express_checkout_helper ) {
		self::$express_checkout_helper = $express_checkout_helper;
	}

	/**
	 * Returns the WC_Payments_Account instance
	 *
	 * @return Account account service instance
	 */
	public static function get_account_service() {
		return self::$account;
	}

	/**
	 * Sets the account service instance.
	 *
	 * @param Account $account The account instance.
	 */
	public static function set_account_service( Account $account ) {
		self::$account = $account;
	}

	/**
	 * Returns the Onboarding_Experiment instance.
	 *
	 * @return OnboardingExperiment
	 */
	public static function get_onboarding_experiment(): OnboardingExperiment {
		return self::$onboarding_experiment;
	}

	/**
	 * Sets the Onboarding_Experiment instance.
	 *
	 * @param OnboardingExperiment $onboarding_experiment The experiment instance.
	 */
	public static function set_onboarding_experiment( OnboardingExperiment $onboarding_experiment ) {
		self::$onboarding_experiment = $onboarding_experiment;
	}

	/**
	 * Returns the WC_Payments_API_Client
	 *
	 * @return ApiClient API Client instance
	 */
	public static function get_payments_api_client() {
		return self::$api_client;
	}

	/**
	 * Returns the WC_Payments_Localization_Service
	 *
	 * @return LocalizationService Localization Service instance
	 */
	public static function get_localization_service() {
		return self::$localization_service;
	}

	/**
	 * Returns the WC_Payments_Settings_Service
	 *
	 * @return SettingsService Localization Service instance
	 */
	public static function get_settings_service() {
		return self::$settings_service;
	}

	/**
	 * Returns the WC_Payments_Action_Scheduler_Service
	 *
	 * @return ActionSchedulerService Action Scheduler Service instance
	 */
	public static function get_action_scheduler_service() {
		return self::$action_scheduler_service;
	}

	/**
	 * Returns the WC_Payments_Fraud_Service instance
	 *
	 * @return FraudService Fraud Service instance
	 */
	public static function get_fraud_service() {
		return self::$fraud_service;
	}

	/**
	 * Returns the WC_Payments_Customer_Service instance
	 *
	 * @return CustomerService  The Customer Service instance.
	 */
	public static function get_customer_service(): CustomerService {
		return self::$customer_service;
	}

	/**
	 * Returns the WC_Payments_Customer_Service_API instance
	 *
	 * @return CustomerServiceApi  The Customer Service instance.
	 */
	public static function get_customer_service_api(): CustomerServiceApi {
		return self::$customer_service_api;
	}

	/**
	 * Returns the order service instance.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\OrderService
	 */
	public static function get_order_service(): \Automattic\WooCommerce\Internal\WooPayments\OrderService {
		return self::$order_service;
	}

	/**
	 * Returns the token service instance.
	 *
	 * @return TokenService
	 */
	public static function get_token_service(): TokenService {
		return self::$token_service;
	}

	/**
	 * Sets the token service instance. This is needed only for tests.
	 *
	 * @param TokenService $token_service Instance of WC_Payments_Token_Service.
	 *
	 * @return void
	 */
	public static function set_token_service( TokenService $token_service ) {
		self::$token_service = $token_service;
	}

	/**
	 * Sets the customer service instance. This is needed only for tests.
	 *
	 * @param CustomerService $customer_service_class Instance of WC_Payments_Customer_Service.
	 *
	 * @return void
	 */
	public static function set_customer_service( CustomerService $customer_service_class ) {
		self::$customer_service = $customer_service_class;
	}

	/**
	 * Returns the WC_Payments_Session_Service instance
	 *
	 * @return SessionService Session Service instance
	 */
	public static function get_session_service() {
		return self::$session_service;
	}

	/**
	 * Registers the payment method with the blocks registry.
	 *
	 * @param \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry $payment_method_registry The registry.
	 */
	public static function register_checkout_gateway( $payment_method_registry ) {
		$payment_method_registry->register( new BlocksPaymentMethod() );
	}

	/**
	 * Disables express checkout gateways in the block editor to prevent
	 * WooCommerce from flagging them as "incompatible with block-based checkout".
	 *
	 * Express checkout methods (Apple Pay, Google Pay, Amazon Pay) are registered
	 * via registerExpressPaymentMethod() in JS with different names than their
	 * PHP gateway IDs, so WooCommerce can't match them and shows a false warning.
	 *
	 * This hook runs at priority 1 on enqueue_block_editor_assets, which fires
	 * only in the block editor — before WC's Checkout block reads $gateway->enabled
	 * at priority 10. It does not affect subscription admin pages, AJAX, or frontend.
	 */
	public static function disable_express_checkout_in_block_editor() {
		foreach ( WC()->payment_gateways()->payment_gateways() as $gateway ) {
			if ( ! $gateway instanceof Gateway ) {
				continue;
			}
			if ( ! $gateway->get_payment_method()->is_express_checkout() ) {
				continue;
			}
			$gateway->enabled = 'no';
		}
	}

	/**
	 * Handles upgrade routines.
	 */
	public static function install_actions() {
		if ( version_compare( self::get_code_version(), get_option( 'woocommerce_woocommerce_payments_version' ), '>' ) ) {
			/**
			 * Fires after WooPayments has been updated to a newer version.
			 *
			 * @since 2.1.0
			 */
			do_action( 'woocommerce_woocommerce_payments_updated' );
			self::update_plugin_version();
		}
	}

	/**
	 * Updates the plugin version in db.
	 */
	public static function update_plugin_version() {
		update_option( 'woocommerce_woocommerce_payments_version', self::get_code_version() );
	}

	/**
	 * Sets the plugin activation timestamp.
	 *
	 * Use add_option so that we don't overwrite the value.
	 */
	public static function set_plugin_activation_timestamp() {
		add_option( 'wcpay_activation_timestamp', time() );
	}

	/**
	 * Adds WCPay notes to the WC-Admin inbox.
	 */
	public static function add_woo_admin_notes() {
		// Do not try to add notes on ajax requests to improve their performance.
		if ( wp_doing_ajax() ) {
			return;
		}

		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '4.4.0', '>=' ) ) {
			NoteSetHttpsForCheckout::possibly_add_note();

			NoteSetUpStripeLink::set_gateway( self::get_gateway() );
			NoteSetUpStripeLink::possibly_add_note();

			NoteStripeBillingDeprecation::possibly_add_note();

			NoteCanceledAuthRemediation::possibly_add_note();
		}

		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '7.5', '<' ) && get_woocommerce_currency() === 'NOK' ) {
			add_filter( 'admin_notices', [ 'WC_Payments', 'wcpay_show_old_woocommerce_for_norway_notice' ] );
		}

		add_filter( 'admin_notices', [ 'WC_Payments', 'wcpay_show_old_woocommerce_for_hungary_sweden_and_czech_republic' ] );
	}

	/**
	 * Removes deprecated notes i.e. no longer required notes.
	 *
	 * @return void
	 */
	public static function remove_deprecated_notes() {
		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '4.4.0', '>=' ) ) {
			NoteQualitativeFeedback::possibly_delete_note();
		}
	}

	/**
	 * Shows an alert notice for Norwegian merchants on WooCommerce 7.4 and below
	 */
	public static function wcpay_show_old_woocommerce_for_norway_notice() {
		?>
		<div class="notice wcpay-notice notice-error">
			<p>
			<?php
			echo Utils::esc_interpolated_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				sprintf(
					/* translators: %1$s: WooCommerce, %2$s: WooPayments, a1: documentation URL */
					__( 'The %1$s version you have installed is not compatible with %2$s for a Norwegian business. Please update %1$s to version 7.5 or above. You can do that via the <a1>the plugins page.</a1>', 'woocommerce' ),
					'WooCommerce',
					'WooPayments'
				),
				[
					'a1' => '<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">',
				]
			)
			?>
			</p>
		</div>
		<?php
	}

	/**
	 * Removes WCPay notes from the WC-Admin inbox.
	 */
	public static function remove_woo_admin_notes() {
		if ( defined( 'WC_VERSION' ) && version_compare( WC_VERSION, '4.4.0', '>=' ) ) {
			self::$remote_note_service->delete_notes();
			NoteQualitativeFeedback::possibly_delete_note();

			NoteSetHttpsForCheckout::possibly_delete_note();

			NoteInstantDepositsEligible::possibly_delete_note();

			NoteSetUpStripeLink::possibly_delete_note();

			NoteStripeBillingDeprecation::possibly_delete_note();

			NoteCanceledAuthRemediation::possibly_delete_note();

			NoteKlarnaAutoEnabled::possibly_delete_note();
		}
	}

	/**
	 * Filter to check if WCPay should operate as usual (the customer can save payment methods at checkout and those payment methods
	 * will only be used on this site), or if saved cards should be available for all the sites on the multisite network.
	 *
	 * NOTE: DON'T USE THIS FILTER. Everything will break. At this moment, it's only intended to be used internally by Automattic.
	 *
	 * @return bool Normal WCPay behavior (false, default) or TRUE if the site should only use network-wide saved payment methods.
	 */
	public static function is_network_saved_cards_enabled() {
		/**
		 * Allows forcing WooPayments to use network-wide saved payment methods across a multisite network.
		 *
		 * @since 2.3.0
		 *
		 * @param bool $enabled Whether the site should only use network-wide saved payment methods.
		 */
		return apply_filters( 'wcpay_force_network_saved_cards', false );
	}

	/**
	 * Registers woopay hooks if the woopay feature flag is enabled.
	 * Removes WooPay webhooks if the merchant is not eligible.
	 *
	 * @return void
	 */
	public static function maybe_register_woopay_hooks() {
		$is_woopay_eligible = Features::is_woopay_eligible(); // Feature flag.
		$is_woopay_enabled  = 'yes' === self::get_gateway()->get_option( 'platform_checkout', 'no' );

		if ( $is_woopay_eligible && $is_woopay_enabled ) {
			add_action( 'wc_ajax_wcpay_init_woopay', [ 'WCPay\\WooPay\\WooPay_Session', 'ajax_init_woopay' ] );
			add_action( 'wc_ajax_wcpay_get_woopay_session', [ 'WCPay\\WooPay\\WooPay_Session', 'ajax_get_woopay_session' ] );
			add_action( 'wc_ajax_wcpay_set_woopay_phone_number', [ 'WCPay\\WooPay\\WooPay_Session', 'ajax_set_woopay_phone_number' ] );
			add_action( 'wc_ajax_wcpay_get_woopay_signature', [ 'WC_Payments', 'ajax_get_woopay_signature' ] );
			add_action( 'wc_ajax_wcpay_get_woopay_minimum_session_data', [ 'WCPay\\WooPay\\WooPay_Session', 'ajax_get_woopay_minimum_session_data' ] );
			// Admin-only endpoint: always accepts appearance write (requires manage_woocommerce).
			add_action( 'wp_ajax_wcpay_admin_set_woopay_appearance', [ 'WCPay\\WooPay\\WooPay_Session', 'ajax_admin_set_woopay_appearance' ] );
			// Shopper endpoint: conditional write (only if slot is empty for current version).
			add_action( 'wc_ajax_wcpay_shopper_set_woopay_appearance', [ 'WCPay\\WooPay\\WooPay_Session', 'ajax_shopper_set_woopay_appearance' ] );

			// This injects the payments API and draft orders into core, so the WooCommerce Blocks plugin is not necessary.
			// We should remove this once both features are available by default in the WC minimum supported version.
			// - The payments API is currently only available in feature builds (with flag `WC_BLOCKS_IS_FEATURE_PLUGIN`).
			// - The Draft order status is available after WC blocks 7.5.0.
			if (
				! defined( 'WC_BLOCKS_IS_FEATURE_PLUGIN' ) &&
				class_exists( 'Automattic\WooCommerce\Blocks\Package' ) &&
				class_exists( 'Automattic\WooCommerce\Blocks\Payments\Api' )
			) {
				// Register payments API.
				$blocks_package_container = \Automattic\WooCommerce\Blocks\Package::container();
				$blocks_package_container->register(
					\Automattic\WooCommerce\Blocks\Payments\Api::class,
					function ( $container ) {
						$payment_method_registry = $container->get( \Automattic\WooCommerce\Blocks\Payments\PaymentMethodRegistry::class );
						$asset_data_registry     = $container->get( \Automattic\WooCommerce\Blocks\Assets\AssetDataRegistry::class );
						return new \Automattic\WooCommerce\Blocks\Payments\Api( $payment_method_registry, $asset_data_registry );
					}
				);
				$blocks_package_container->get( \Automattic\WooCommerce\Blocks\Payments\Api::class );

				// Register draft orders.
				$draft_orders = $blocks_package_container->get( \Automattic\WooCommerce\Blocks\Domain\Services\DraftOrders::class );

				add_filter( 'wc_order_statuses', [ $draft_orders, 'register_draft_order_status' ] );
				add_filter( 'woocommerce_register_shop_order_post_statuses', [ $draft_orders, 'register_draft_order_post_status' ] );
				add_filter( 'woocommerce_analytics_excluded_order_statuses', [ $draft_orders, 'append_draft_order_post_status' ] );
				add_filter( 'woocommerce_valid_order_statuses_for_payment', [ $draft_orders, 'append_draft_order_post_status' ] );
				add_filter( 'woocommerce_valid_order_statuses_for_payment_complete', [ $draft_orders, 'append_draft_order_post_status' ] );
				// Hook into the query to retrieve My Account orders so draft status is excluded.
				add_action( 'woocommerce_my_account_my_orders_query', [ $draft_orders, 'delete_draft_order_post_status_from_args' ] );
				add_action( 'woocommerce_cleanup_draft_orders', [ $draft_orders, 'delete_expired_draft_orders' ] );
				add_action( 'admin_init', [ $draft_orders, 'install' ] );
			}

			( new WooPayOrderStatusSync( self::$api_client, self::$account ) )->init_hooks();
		}
	}

	/**
	 * Initializes woopay direct checkout if the woopay feature flag is enabled.
	 *
	 * @return void
	 */
	public static function maybe_init_woopay_direct_checkout() {
		if ( ! Features::is_woopay_direct_checkout_enabled() ) {
			return;
		}

		$woopay_direct_checkout = new WooPayDirectCheckout( self::$woopay_util );
		$woopay_direct_checkout->init();
	}

	/**
	 * Validates whether the common config script should be enqueued and enqueues it.
	 *
	 * If the express checkout button is disabled on the cart page, the common config
	 * script needs to be enqueued to ensure `wcpayConfig` is available on the cart page.
	 *
	 * @return void
	 */
	public static function validate_and_enqueue_woopay_common_config_script() {
		$is_express_button_disabled_on_cart = self::get_express_checkout_helper()->is_cart()
			&& ! self::get_express_checkout_helper()->is_express_checkout_method_enabled_at( 'cart', 'woopay' );

		if ( $is_express_button_disabled_on_cart ) {
			self::enqueue_woopay_common_config_script();
		}
	}

	/**
	 * Enqueues the common config script.
	 * Only enqueues if the full config hasn't already been loaded via express button scripts.
	 *
	 * @return void
	 */
	public static function enqueue_woopay_common_config_script() {
		// Skip if the express button script is already enqueued/registered, as it includes the full config.
		if ( wp_script_is( 'WCPAY_WOOPAY_EXPRESS_BUTTON', 'enqueued' ) || wp_script_is( 'WCPAY_WOOPAY_EXPRESS_BUTTON', 'registered' ) ) {
			return;
		}

		try {
			// is_test() throws if the class 'Mode' has not been initialized.
			$is_test_mode = self::mode()->is_test();
		} catch ( Exception $e ) {
			// Default to false if the class 'Mode' has not been initialized.
			$is_test_mode = false;
		}

		$common_config = [
			'woopayHost'                    => WooPayUtilities::get_woopay_url(),
			'testMode'                      => $is_test_mode,
			'wcAjaxUrl'                     => WC_AJAX::get_endpoint( '%%endpoint%%' ),
			'woopaySessionNonce'            => wp_create_nonce( 'woopay_session_nonce' ),
			'woopayMerchantId'              => Jetpack_Options::get_option( 'id' ),
			'isWooPayDirectCheckoutEnabled' => Features::is_woopay_direct_checkout_enabled(),
			'platformTrackerNonce'          => wp_create_nonce( 'platform_tracks_nonce' ),
			'ajaxUrl'                       => admin_url( 'admin-ajax.php' ),
			'woopayMinimumSessionData'      => WooPaySession::get_woopay_minimum_session_data(),
		];

		wp_register_script( 'WCPAY_WOOPAY_COMMON_CONFIG', false, [], WCPAY_VERSION_NUMBER, false );
		wp_add_inline_script(
			'WCPAY_WOOPAY_COMMON_CONFIG',
			'var wcpayConfig = Object.assign( wcpayConfig || {}, ' . wp_json_encode( $common_config ) . ' );',
			'before'
		);
		wp_enqueue_script( 'WCPAY_WOOPAY_COMMON_CONFIG' );
	}

	/**
	 * Enqueues the common config script if the WooPay Direct Checkout flow is
	 * enabled and the express checkout button is disabled on the cart page.
	 *
	 * @param bool $should_enqueue Whether the script should be enqueued.
	 *
	 * @return void
	 */
	public static function maybe_enqueue_woopay_common_config_script( $should_enqueue ) {
		if ( ! $should_enqueue ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', [ 'WC_Payments', 'validate_and_enqueue_woopay_common_config_script' ] );
	}

	/**
	 * Initializes express checkout buttons if payments are enabled
	 *
	 * @return void
	 */
	public static function maybe_display_express_checkout_buttons() {
		// None of the handlers' hooks can fire on cron or XML-RPC requests.
		if ( wp_doing_cron() || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) ) {
			return;
		}

		if ( Features::are_payments_enabled() ) {
			$woopay_button_handler = new WooPayButtonHandler( self::$account, self::get_gateway(), self::$woopay_util, self::get_express_checkout_helper() );

			$express_checkout_ajax_handler           = new ExpressCheckoutAjaxHandler( self::get_express_checkout_helper() );
			$express_checkout_element_button_handler = new ExpressCheckoutButtonHandler( self::$account, self::get_gateway(), self::get_express_checkout_helper(), $express_checkout_ajax_handler );
			$express_checkout_button_display_handler = new ExpressCheckoutButtonDisplayHandler( self::get_gateway(), $woopay_button_handler, $express_checkout_element_button_handler, $express_checkout_ajax_handler, self::get_express_checkout_helper() );
			$express_checkout_button_display_handler->init();
		}
	}

	/**
	 * Bootstraps the Store API cart extension on `woocommerce_blocks_loaded`.
	 *
	 * @return void
	 */
	public static function register_express_checkout_store_api_extension() {
		$extension = new ExpressCheckoutStoreApiExtension(
			self::get_express_checkout_helper(),
			self::get_gateway()
		);
		$extension->init();
	}

	/**
	 * Retrieve a woopay request signature.
	 *
	 * @return void
	 */
	public static function ajax_get_woopay_signature() {
		$is_nonce_valid = check_ajax_referer( 'woopay_signature_nonce', false, false );

		if ( ! $is_nonce_valid ) {
			wp_send_json_error(
				__( 'You aren’t authorized to do that.', 'woocommerce' ),
				403
			);
		}

		$woopay_util = new WooPayUtilities();

		$signature = $woopay_util->get_woopay_request_signature();

		wp_send_json_success(
			[
				'signature' => $signature,
			],
			200
		);
	}

	/**
	 * Get cart total.
	 */
	public static function ajax_get_cart_total() {
		check_ajax_referer( 'wcpay-get-cart-total', 'security' );

		if ( ! defined( 'WOOCOMMERCE_CART' ) ) {
			define( 'WOOCOMMERCE_CART', true );
		}

		if ( ! defined( 'WOOCOMMERCE_CHECKOUT' ) ) {
			define( 'WOOCOMMERCE_CHECKOUT', true );
		}

		WC()->cart->calculate_totals();

		$cart_total    = WC()->cart->total;
		$currency_code = get_woocommerce_currency();

		wp_send_json( [ 'total' => Utils::prepare_amount( $cart_total, $currency_code ) ] );
	}

	/**
	 * Check if BNPL is available for the given price, currency, and country.
	 */
	public static function ajax_check_bnpl_availability() {
		check_ajax_referer( 'wcpay-is-bnpl-available', 'security' );

		$price    = floatval( $_POST['price'] );
		$currency = sanitize_text_field( wp_unslash( $_POST['currency'] ) );
		$country  = sanitize_text_field( wp_unslash( $_POST['country'] ) );

		$active_bnpl_payment_methods = Utils::get_active_bnpl_payment_method_ids( self::get_gateway() );

		$is_available = Utils::is_any_bnpl_method_available( $active_bnpl_payment_methods, $country, $currency, $price );

		wp_send_json_success( [ 'is_available' => $is_available ] );
	}

	/**
	 * Adds custom email field.
	 */
	public static function woopay_fields_before_billing_details() {
		$checkout = WC()->checkout();

		echo '<div class="woocommerce-billing-fields" id="contact_details">';

		echo '<h3>' . esc_html( __( 'Contact information', 'woocommerce' ) ) . '</h3>';

		echo '<div class="woocommerce-billing-fields__field-wrapper">';
		woocommerce_form_field(
			'billing_email',
			[
				'type'        => 'email',
				'label'       => __( 'Email address', 'woocommerce' ),
				'class'       => [ 'form-row-wide woopay-billing-email' ],
				'input_class' => [ 'woopay-billing-email-input' ],
				'validate'    => [ 'email' ],
				'required'    => true,
			],
			$checkout->get_value( 'billing_email' )
		);

		echo '</div>';
		echo '</div>';

		// Ensure WC Blocks styles are enqueued so the spinner will show.
		// This style is not enqueued be default when using a block theme and classic checkout.
		wp_enqueue_style( 'wc-blocks-style' );
	}

	/**
	 * Hide the core email field
	 *
	 * @param string $field The checkout field being filtered.
	 * @param string $key The field key.
	 * @param mixed  $args Field arguments.
	 * @param string $_unused_value Field value.
	 * @return string
	 */
	public static function filter_woocommerce_form_field_woopay_email( $field, $key, $args, $_unused_value ) {
		$class = $args['class'][0];
		if ( false === strpos( $class, 'woopay-billing-email' ) && is_checkout() && ! is_checkout_pay_page() ) {
			$field = '';
		}
		return $field;
	}

	/**
	 * Enqueue cart page scripts.
	 *
	 * @return void
	 */
	public static function enqueue_cart_scripts() {
		if ( ! Utils::is_cart_page() || ! self::get_gateway()->is_enabled() ) {
			return;
		}

		self::register_script_with_dependencies( 'WCPAY_CART', 'dist/cart' );
		wp_enqueue_script( 'WCPAY_CART' );

		if ( Utils::is_cart_block() ) {
			// WC Core introduced a change ( https://github.com/woocommerce/woocommerce/pull/48010 ) that delays the registration of `wc-cart-block-frontend`.
			// we need to conditionally add it to avoid polluting the logs with notices.
			// by the time WordPress outputs scripts in the footer, WC Core's lazy registration has already run (the cart block renders before `wp_footer`).
			$cart_block_deps = wp_script_is( 'wc-cart-block-frontend', 'registered' ) ? [ 'wc-cart-block-frontend' ] : [];
			self::register_script_with_dependencies( 'WCPAY_BNPL_CART_BLOCK', 'dist/bnpl-cart-block', $cart_block_deps );
			if ( [] !== Utils::get_active_bnpl_payment_method_ids( self::get_gateway() ) ) {
				wp_enqueue_script( 'WCPAY_BNPL_CART_BLOCK' );
			}

			// Enqueue cart block styles.
			Utils::enqueue_style(
				'WCPAY_CART_BLOCK',
				AssetLocator::get_url( 'dist/cart-block.css' ),
				[],
				self::get_file_version( 'dist/cart-block.css' ),
				'all'
			);
		}
	}

	/**
	 * Register woopay hooks and scripts if feature is available.
	 *
	 * @return void
	 */
	public static function init_woopay() {
		// Load woopay save user section if feature is enabled.
		if ( self::$woopay_util->should_enable_woopay( self::get_gateway() ) ) {
			// Update email field location.
			add_action( 'woocommerce_checkout_billing', [ 'WC_Payments', 'woopay_fields_before_billing_details' ], -50 );
			add_filter( 'woocommerce_form_field_email', [ 'WC_Payments', 'filter_woocommerce_form_field_woopay_email' ], 20, 4 );
			add_action( 'woocommerce_checkout_process', [ 'WC_Payments', 'maybe_show_woopay_phone_number_error' ] );

			( new WooPaySaveUser() )->init_hooks();
		}
	}

	/**
	 * Load stripe site messaging script.
	 *
	 * @return void
	 */
	public static function load_stripe_bnpl_site_messaging() {
		// The messaging element shall not be shown for subscription products.
		// As we are not too deep into subscriptions API, we follow simplistic approach for now.
		$is_subscription            = false;
		$cart_contains_subscription = false;
		$are_subscriptions_enabled  = class_exists( 'WC_Subscriptions' ) || class_exists( 'WC_Subscriptions_Core_Plugin' );
		if ( $are_subscriptions_enabled ) {
			global $product;
			$is_subscription            = $product && WC_Subscriptions_Product::is_subscription( $product );
			$cart_contains_subscription = is_cart() && WC_Subscriptions_Cart::cart_contains_subscription();
		}

		if ( ! $is_subscription && ! $cart_contains_subscription ) {
			$stripe_site_messaging = new PaymentMethodMessagingElement( self::$account, self::$card_gateway );
			echo wp_kses( $stripe_site_messaging->init() ?? '', 'post' );
		}
	}

	/**
	 * Load webpack runtime script, only if SCRIPT_DEBUG is enabled and the script exists.
	 * Required for webpack server with HMR.
	 *
	 * @return void
	 */
	public static function enqueue_dev_runtime_scripts() {
		if ( ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ) && file_exists( AssetLocator::get_path( 'dist/runtime.js' ) ) ) {
			wp_enqueue_script( 'WCPAY_RUNTIME', AssetLocator::get_url( 'dist/runtime.js' ), [], self::get_file_version( 'dist/runtime.js' ), true );
		}
	}

	/**
	 * Creates a new request object for a server call.
	 *
	 * @param  string $class_name The name of the request class. Must extend WCPay\Core\Server\Request.
	 * @param  mixed  $id         The item ID, if the request needs it (Optional).
	 * @return Request
	 * @throws Exception          If the request class is not really a request.
	 */
	public static function create_request( $class_name, $id = null ) {
		/**
		 * Used for unit tests only, as requests have dependencies, which are not publicly available in live mode.
		 *
		 * @since 5.6.0
		 *
		 * @param Request|null $request    Null by default; if a filter returns a request, it will be used.
		 * @param string       $class_name The name of the request class.
		 * @param mixed        $id         The item ID, if the request needs it.
		 */
		$request = apply_filters( 'wcpay_create_request', null, $class_name, $id );
		if ( $request instanceof Request ) {
			return $request;
		}

		if ( ! is_subclass_of( $class_name, Request::class ) ) {
			throw new Exception(
				sprintf(
					'WC_Payments::create_request() requires a class, which extends %s, %s provided instead',
					Request::class,
					$class_name
				)
			);
		}

		return new $class_name( self::get_payments_api_client(), self::get_wc_payments_http(), $id );
	}

	/**
	 * Inject an inline script with WCPay assets properties.
	 * window.wcpayAssets.url – Dist URL, required to properly load chunks on sites with JS concatenation enabled.
	 *
	 * @return void
	 */
	public static function enqueue_assets_script() {
		wp_register_script( 'WCPAY_ASSETS', false, [], WCPAY_VERSION_NUMBER, false );
		wp_enqueue_script( 'WCPAY_ASSETS' );
		wp_localize_script(
			'WCPAY_ASSETS',
			'wcpayAssets',
			[
				'url' => AssetLocator::get_url( 'dist/' ),
			]
		);
	}

	/**
	 * Shows an alert notice for Hungarian, Sweden, and Czech Republic merchants on WooCommerce 7.4 and below
	 */
	public static function wcpay_show_old_woocommerce_for_hungary_sweden_and_czech_republic() {
		$currencies        = [ 'HUF', 'SEK', 'CZK' ];
		$store_currency    = get_woocommerce_currency();
		$should_show_error = in_array( $store_currency, $currencies, true );

		if ( ! defined( 'WC_VERSION' ) || ! version_compare( WC_VERSION, '7.8', '<' ) || ! $should_show_error ) {
			return;
		}

		$notice = '';

		switch ( $store_currency ) {
			case 'HUF':
				/* translators: %1$s: WooCommerce , %2$s: WooPayments, %3$s: The current WooCommerce version used by the store */
				$notice = __( 'The %1$s version you have installed is not compatible with %2$s for a Hungarian business. Please update %1$s to version 7.8 or above (you are using %3$s). You can do that via the <a1>the plugins page.</a1>', 'woocommerce' );
				break;
			case 'SEK':
				/* translators: %1$s: WooCommerce , %2$s: WooPayments, %3$s: The current WooCommerce version used by the store */
				$notice = __( 'The %1$s version you have installed is not compatible with %2$s for a Swedish business. Please update %1$s to version 7.8 or above (you are using %3$s). You can do that via the <a1>the plugins page.</a1>', 'woocommerce' );
				break;
			case 'CZK':
				/* translators: %1$s: WooCommerce , %2$s: WooPayments, %3$s: The current WooCommerce version used by the store */
				$notice = __( 'The %1$s version you have installed is not compatible with %2$s for a Czech Republic business. Please update %1$s to version 7.8 or above (you are using %3$s). You can do that via the <a1>the plugins page.</a1>', 'woocommerce' );
				break;
		}

		?>
		<div class="notice wcpay-notice notice-error">
			<p>
			<?php
			echo Utils::esc_interpolated_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				sprintf(
					$notice,
					'WooCommerce',
					'WooPayments',
					esc_html( WC_VERSION )
				),
				[
					'a1' => '<a href="' . esc_url( admin_url( 'plugins.php' ) ) . '">',
				]
			)
			?>
			</p>
		</div>
		<?php
	}

	/**
	 * Disable the WCPay Subscriptions feature on WooPayments plugin update if it's enabled and the store is no longer eligible.
	 *
	 * @see Features::is_wcpay_subscriptions_eligible() for eligibility criteria.
	 */
	public static function maybe_disable_wcpay_subscriptions_on_update() {
		// Requests that activate plugins run without a subscriptions engine, so they can't tell whether the store has subscriptions.
		if ( ! function_exists( 'wcs_get_subscriptions' ) ) {
			return;
		}

		if ( Features::is_wcpay_subscriptions_enabled() && ( class_exists( 'WC_Subscriptions' ) || ! Features::is_wcpay_subscriptions_eligible() ) ) {
			update_option( Features::WCPAY_SUBSCRIPTIONS_FLAG_NAME, '0' );
		}
	}

	/**
	 * Show error when WooPay opt-in is checked but no phone number was typed.
	 */
	public static function maybe_show_woopay_phone_number_error() {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( isset( $_POST['save_user_in_woopay'] ) && 'true' === $_POST['save_user_in_woopay'] ) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( ! isset( $_POST['woopay_user_phone_field'] ) || ! isset( $_POST['woopay_user_phone_field']['no-country-code'] ) || empty( $_POST['woopay_user_phone_field']['no-country-code'] ) ) {
				wc_add_notice( '<strong>' . __( 'Mobile Number', 'woocommerce' ) . '</strong> ' . __( 'is required to create an WooPay account.', 'woocommerce' ), 'error' );
			}
		}
	}

	/**
	 * Removes the Stripe Billing deprecation note when WooCommerce Subscriptions is installed.
	 *
	 * @param string $plugin The plugin being activated.
	 */
	public static function maybe_remove_stripe_billing_deprecation_note( $plugin ) {
		if ( 'woocommerce-subscriptions/woocommerce-subscriptions.php' === $plugin || 'woocommerce-com-woocommerce-subscriptions/woocommerce-subscriptions.php' === $plugin ) {
			NoteStripeBillingDeprecation::possibly_delete_note();
		}
	}

	/**
	 * Update the Stripe Billing deprecation note.
	 */
	public static function maybe_update_stripe_billing_deprecation_note() {
		// If bundled subscriptions are not enabled or WooCommerce Subscriptions is active, do not update the note.
		$has_bundled_subs = Features::is_wcpay_subscriptions_enabled() || Features::is_stripe_billing_enabled();

		if ( ! $has_bundled_subs || class_exists( 'WC_Subscriptions' ) ) {
			return;
		}

		NoteStripeBillingDeprecation::possibly_update_note();
	}

	/**
	 * Create the HTTP instantiation.
	 *
	 * @return HttpInterface
	 */
	private static function get_wc_payments_http() {
		/**
		 * Allows replacing the HTTP client used for WooPayments API requests.
		 *
		 * @since 1.5.0
		 *
		 * @param HttpInterface|null $http_class The HTTP client instance, or null to use the default.
		 */
		$http_class = apply_filters( 'wc_payments_http', null );

		if ( ! $http_class instanceof HttpInterface ) {
			$http_class = new Http( new \Automattic\Jetpack\Connection\Manager( 'woocommerce-payments' ) );
			$http_class->init_hooks();
		}

		return $http_class;
	}

	/**
	 * Determines whether we should load Stripe Billing integration classes.
	 *
	 * Return true when:
	 *  - the WCPay Subscriptions feature is enabled & the Woo Subscriptions plugin isn't active, or
	 *  - Woo Subscriptions plugin is active and Stripe Billing is enabled or there are Stripe Billing Subscriptions.
	 *
	 * @see Features::should_use_stripe_billing()
	 *
	 * @return bool
	 */
	private static function should_load_stripe_billing_integration() {
		if ( Features::should_use_stripe_billing() ) {
			return true;
		}

		if ( ! function_exists( 'wcs_get_orders_with_meta_query' ) ) {
			return false;
		}

		// If there are any Stripe Billing Subscriptions, we should load the Stripe Billing integration classes. eg while a migration is in progress, or to support legacy subscriptions.
		$result = wcs_get_orders_with_meta_query(
			[
				'status'     => 'any',
				'return'     => 'ids',
				'type'       => 'shop_subscription',
				'limit'      => 1, // We only need to know if there are any - at least 1.
				'meta_query' => [ // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					[
						'key'     => '_wcpay_subscription_id',
						'compare' => 'EXISTS',
					],
				],
			]
		);

		return (bool) ( is_countable( $result ) ? count( $result ) : 0 );
	}

	/**
	 * Registers the REST API controllers.
	 */
	private static function register_rest_controllers() {
		$accounts_controller = new AccountsRestController( self::$api_client );
		$accounts_controller->register_routes();

		$deposits_controller = new DepositsRestController( self::$api_client );
		$deposits_controller->register_routes();

		$transactions_controller = new TransactionsRestController( self::$api_client );
		$transactions_controller->register_routes();

		$disputes_controller = new DisputesRestController( self::$api_client );
		$disputes_controller->register_routes();

		$early_fraud_warnings_controller = new EarlyFraudWarningsRestController( self::$api_client, self::$order_service, self::$database_cache );
		$early_fraud_warnings_controller->register_routes();

		$dispute_readiness_controller = new DisputeReadinessRestController( self::$api_client, wcpay_get_container()->get( DisputeReadinessService::class ) );
		$dispute_readiness_controller->register_routes();

		$charges_controller = new ChargesRestController( self::$api_client );
		$charges_controller->register_routes();

		$conn_tokens_controller = new ConnectionTokensRestController( self::$api_client );
		$conn_tokens_controller->register_routes();

		$orders_controller = new OrdersRestController( self::$api_client, self::get_gateway(), self::$customer_service, self::$order_service );
		$orders_controller->register_routes();

		$fraud_outcomes_controller = new FraudOutcomesRestController( self::$api_client );
		$fraud_outcomes_controller->register_routes();

		$timeline_controller = new TimelineRestController( self::$api_client );
		$timeline_controller->register_routes();

		$webhook_controller = new WebhookRestController( self::$api_client, self::$webhook_processing_service );
		$webhook_controller->register_routes();

		$tos_controller = new TosRestController( self::$api_client, self::get_gateway(), self::$account );
		$tos_controller->register_routes();

		$accounts_controller = new TerminalLocationsRestController( self::$api_client );
		$accounts_controller->register_routes();

		$settings_controller = new SettingsRestController( self::$api_client, self::get_gateway(), self::$account, self::$pm_promotions_service );
		$settings_controller->register_routes();

		$settings_option_controller = new SettingsOptionRestController( self::$api_client );
		$settings_option_controller->register_routes();

		$charges_controller = new ReaderRestController( self::$api_client, self::get_gateway(), self::$in_person_payments_receipts_service );
		$charges_controller->register_routes();

		$files_controller = new FilesRestController( self::$api_client );
		$files_controller->register_routes();

		$capital_controller = new CapitalRestController( self::$api_client );
		$capital_controller->register_routes();

		$promotions_controller = new PaymentMethodPromotionsRestController( self::$api_client, self::$pm_promotions_service );
		$promotions_controller->register_routes();

		$onboarding_controller = new OnboardingRestController( self::$api_client, self::$onboarding_service );
		$onboarding_controller->register_routes();

		$customer_controller = new CustomerRestController( self::$api_client, self::$customer_service );
		$customer_controller->register_routes();

		$refunds_controller = new RefundsRestController( self::$api_client );
		$refunds_controller->register_routes();

		if ( Features::is_documents_section_enabled() ) {
			$documents_controller = new DocumentsRestController( self::$api_client );
			$documents_controller->register_routes();

			$vat_controller = new VatRestController( self::$api_client );
			$vat_controller->register_routes();
		}

		$payment_intents_controller = new PaymentIntentsRestController(
			self::$api_client,
			self::get_gateway(),
			wcpay_get_container()->get( OrderService::class ),
			wcpay_get_container()->get( Level3Service::class )
		);
		$payment_intents_controller->register_routes();

		$authorizations_controller = new AuthorizationsRestController( self::$api_client );
		$authorizations_controller->register_routes();

		$reports_transactions_controller = new ReportsTransactionsRestController( self::$api_client );
		$reports_transactions_controller->register_routes();

		$reports_fees_controller = new ReportsFeesRestController( self::$api_client );
		$reports_fees_controller->register_routes();

		$reports_balance_controller = new ReportsBalanceRestController( self::$api_client );
		$reports_balance_controller->register_routes();

		$reports_authorizations_controller = new ReportsAuthorizationsRestController( self::$api_client );
		$reports_authorizations_controller->register_routes();

		$survey_controller = new SurveyRestController( self::get_wc_payments_http() );
		$survey_controller->register_routes();

		$woopay_session_controller = new WooPaySessionRestController();
		$woopay_session_controller->register_routes();
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments', false ) || \class_alias( WooPayments::class, 'WC_Payments', false );
