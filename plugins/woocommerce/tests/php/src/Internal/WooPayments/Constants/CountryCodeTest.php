<?php
/**
 * Class Country_Code_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Constants;

use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * Country_Code_Test unit tests.
 */
class CountryCodeTest extends WooPaymentsUnitTestCase {

	public function test_stripe_supported_countries() {
		$this->assertEquals( 'AU', CountryCode::AUSTRALIA );
		$this->assertEquals( 'AT', CountryCode::AUSTRIA );
		$this->assertEquals( 'BE', CountryCode::BELGIUM );
		$this->assertEquals( 'BR', CountryCode::BRAZIL );
		$this->assertEquals( 'BG', CountryCode::BULGARIA );
		$this->assertEquals( 'CA', CountryCode::CANADA );
		$this->assertEquals( 'HR', CountryCode::CROATIA );
		$this->assertEquals( 'CY', CountryCode::CYPRUS );
		$this->assertEquals( 'CZ', CountryCode::CZECHIA );
		$this->assertEquals( 'DK', CountryCode::DENMARK );
		$this->assertEquals( 'EE', CountryCode::ESTONIA );
		$this->assertEquals( 'FI', CountryCode::FINLAND );
		$this->assertEquals( 'FR', CountryCode::FRANCE );
		$this->assertEquals( 'DE', CountryCode::GERMANY );
		$this->assertEquals( 'GH', CountryCode::GHANA );
		$this->assertEquals( 'GI', CountryCode::GIBRALTAR );
		$this->assertEquals( 'GR', CountryCode::GREECE );
		$this->assertEquals( 'HK', CountryCode::HONG_KONG );
		$this->assertEquals( 'HU', CountryCode::HUNGARY );
		$this->assertEquals( 'IN', CountryCode::INDIA );
		$this->assertEquals( 'ID', CountryCode::INDONESIA );
		$this->assertEquals( 'IE', CountryCode::IRELAND );
		$this->assertEquals( 'IT', CountryCode::ITALY );
		$this->assertEquals( 'JP', CountryCode::JAPAN );
		$this->assertEquals( 'KE', CountryCode::KENYA );
		$this->assertEquals( 'LV', CountryCode::LATVIA );
		$this->assertEquals( 'LI', CountryCode::LIECHTENSTEIN );
		$this->assertEquals( 'LT', CountryCode::LITHUANIA );
		$this->assertEquals( 'LU', CountryCode::LUXEMBOURG );
		$this->assertEquals( 'MY', CountryCode::MALAYSIA );
		$this->assertEquals( 'MT', CountryCode::MALTA );
		$this->assertEquals( 'MX', CountryCode::MEXICO );
		$this->assertEquals( 'NL', CountryCode::NETHERLANDS );
		$this->assertEquals( 'NZ', CountryCode::NEW_ZEALAND );
		$this->assertEquals( 'NG', CountryCode::NIGERIA );
		$this->assertEquals( 'NO', CountryCode::NORWAY );
		$this->assertEquals( 'PL', CountryCode::POLAND );
		$this->assertEquals( 'PT', CountryCode::PORTUGAL );
		$this->assertEquals( 'RO', CountryCode::ROMANIA );
		$this->assertEquals( 'SG', CountryCode::SINGAPORE );
		$this->assertEquals( 'SK', CountryCode::SLOVAKIA );
		$this->assertEquals( 'SI', CountryCode::SLOVENIA );
		$this->assertEquals( 'ZA', CountryCode::SOUTH_AFRICA );
		$this->assertEquals( 'ES', CountryCode::SPAIN );
		$this->assertEquals( 'SE', CountryCode::SWEDEN );
		$this->assertEquals( 'CH', CountryCode::SWITZERLAND );
		$this->assertEquals( 'TH', CountryCode::THAILAND );
		$this->assertEquals( 'AE', CountryCode::UNITED_ARAB_EMIRATES );
		$this->assertEquals( 'GB', CountryCode::UNITED_KINGDOM );
		$this->assertEquals( 'US', CountryCode::UNITED_STATES );
	}
}
