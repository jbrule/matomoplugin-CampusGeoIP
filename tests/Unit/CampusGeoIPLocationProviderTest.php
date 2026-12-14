<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\CampusGeoIP\LocationProvider\CampusGeoIPLocationProvider;
use Piwik\Plugins\UserCountry\LocationProvider;

/**
 * @group CampusGeoIP
 * @group CampusGeoIPLocationProviderTest
 * @group Plugins
 */
class CampusGeoIPLocationProviderTest extends TestCase
{
    public function test_getInfo_shouldDescribeTheProvider(): void
    {
        $info = (new CampusGeoIPLocationProvider())->getInfo();

        $this->assertSame('campusgeoip', $info['id']);
        $this->assertSame('Campus Geo IP', $info['title']);
        $this->assertNotEmpty($info['description']);
        $this->assertSame(4, $info['order']);
    }

    public function test_id_shouldMatchTheIdUsedByTheSystemSettingsAndDeactivation(): void
    {
        // SystemSettings and CampusGeoIP::deactivate() compare against the literal id.
        $this->assertSame('campusgeoip', CampusGeoIPLocationProvider::ID);
    }

    public function test_isWorking_shouldAlwaysBeTrue(): void
    {
        $this->assertTrue((new CampusGeoIPLocationProvider())->isWorking());
    }

    public function test_getSupportedLocationInfo_shouldAdvertiseEveryFieldTheProviderFills(): void
    {
        $supported = (new CampusGeoIPLocationProvider())->getSupportedLocationInfo();

        $this->assertEqualsCanonicalizing(
            [
                LocationProvider::COUNTRY_CODE_KEY,
                LocationProvider::REGION_CODE_KEY,
                LocationProvider::CITY_NAME_KEY,
                LocationProvider::LATITUDE_KEY,
                LocationProvider::LONGITUDE_KEY,
                LocationProvider::ISP_KEY,
                LocationProvider::ORG_KEY,
            ],
            array_keys($supported)
        );
        $this->assertSame([true], array_values(array_unique($supported)));
    }
}
