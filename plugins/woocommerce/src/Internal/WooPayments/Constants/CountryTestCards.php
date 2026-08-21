<?php
/**
 * Class Country_Test_Cards
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Constants;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}


/**
 * Class handling country-specific test card numbers for WooPayments
 */
class CountryTestCards extends BaseConstant {
	/**
	 * Map of country codes to their test card numbers
	 * Source: https://docs.stripe.com/testing?testing-method=card-numbers#international-cards
	 *
	 * @var array
	 */
	private static $country_test_cards = [
		CountryCode::UNITED_STATES        => '4242 4242 4242 4242',
		CountryCode::ARGENTINA            => '4000 0003 2000 0021',
		CountryCode::BRAZIL               => '4000 0007 6000 0002',
		CountryCode::CANADA               => '4000 0012 4000 0000',
		CountryCode::CHILE                => '4000 0015 2000 0001',
		CountryCode::COLOMBIA             => '4000 0017 0000 0003',
		CountryCode::COSTA_RICA           => '4000 0018 8000 0005',
		CountryCode::ECUADOR              => '4000 0021 8000 0000',
		CountryCode::MEXICO               => '4000 0048 4000 8001',
		CountryCode::PANAMA               => '4000 0059 1000 0000',
		CountryCode::PARAGUAY             => '4000 0060 0000 0066',
		CountryCode::PERU                 => '4000 0060 4000 0068',
		CountryCode::URUGUAY              => '4000 0085 8000 0003',
		CountryCode::UNITED_ARAB_EMIRATES => '4000 0078 4000 0001',
		CountryCode::AUSTRIA              => '4000 0004 0000 0008',
		CountryCode::BELGIUM              => '4000 0005 6000 0004',
		CountryCode::BULGARIA             => '4000 0010 0000 0000',
		CountryCode::BELARUS              => '4000 0011 2000 0005',
		CountryCode::CROATIA              => '4000 0019 1000 0009',
		CountryCode::CYPRUS               => '4000 0019 6000 0008',
		CountryCode::CZECHIA              => '4000 0020 3000 0002',
		CountryCode::DENMARK              => '4000 0020 8000 0001',
		CountryCode::ESTONIA              => '4000 0023 3000 0009',
		CountryCode::FINLAND              => '4000 0024 6000 0001',
		CountryCode::FRANCE               => '4000 0025 0000 0003',
		CountryCode::GERMANY              => '4000 0027 6000 0016',
		CountryCode::GIBRALTAR            => '4000 0029 2000 0005',
		CountryCode::GREECE               => '4000 0030 0000 0030',
		CountryCode::HUNGARY              => '4000 0034 8000 0005',
		CountryCode::IRELAND              => '4000 0037 2000 0005',
		CountryCode::ITALY                => '4000 0038 0000 0008',
		CountryCode::LATVIA               => '4000 0042 8000 0005',
		CountryCode::LIECHTENSTEIN        => '4000 0043 8000 0004',
		CountryCode::LITHUANIA            => '4000 0044 0000 0000',
		CountryCode::LUXEMBOURG           => '4000 0044 2000 0006',
		CountryCode::MALTA                => '4000 0047 0000 0007',
		CountryCode::NETHERLANDS          => '4000 0052 8000 0002',
		CountryCode::NORWAY               => '4000 0057 8000 0007',
		CountryCode::POLAND               => '4000 0061 6000 0005',
		CountryCode::PORTUGAL             => '4000 0062 0000 0007',
		CountryCode::ROMANIA              => '4000 0064 2000 0001',
		CountryCode::SAUDI_ARABIA         => '4000 0068 2000 0007',
		CountryCode::SLOVENIA             => '4000 0070 5000 0006',
		CountryCode::SLOVAKIA             => '4000 0070 3000 0001',
		CountryCode::SPAIN                => '4000 0072 4000 0007',
		CountryCode::SWEDEN               => '4000 0075 2000 0008',
		CountryCode::SWITZERLAND          => '4000 0075 6000 0009',
		CountryCode::UNITED_KINGDOM       => '4000 0082 6000 0000',
		CountryCode::AUSTRALIA            => '4000 0003 6000 0006',
		CountryCode::CHINA                => '4000 0015 6000 0002',
		CountryCode::HONG_KONG            => '4000 0034 4000 0004',
		CountryCode::INDIA                => '4000 0035 6000 0008',
		CountryCode::JAPAN                => '4000 0039 2000 0003',
		CountryCode::MALAYSIA             => '4000 0045 8000 0002',
		CountryCode::NEW_ZEALAND          => '4000 0055 4000 0008',
		CountryCode::SINGAPORE            => '4000 0070 2000 0003',
		CountryCode::TAIWAN               => '4000 0015 8000 0008',
		CountryCode::THAILAND             => '4000 0076 4000 0003',
	];

	/**
	 * Get test card number for a specific country.
	 *
	 * @param string $country_code Two-letter country code.
	 * @return string Test card number
	 */
	public static function get_test_card_for_country( string $country_code ) {
		return self::$country_test_cards[ $country_code ] ?? self::$country_test_cards[ CountryCode::UNITED_STATES ];
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Constants\\Country_Test_Cards', false ) || \class_alias( CountryTestCards::class, 'WCPay\\Constants\\Country_Test_Cards', false );
