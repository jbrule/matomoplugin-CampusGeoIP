<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Integration;

use Piwik\Plugins\CampusGeoIP\CampusGeoIP;
use Piwik\Plugins\CampusGeoIP\LocationProvider\CampusGeoIPLocationProvider;
use Piwik\Plugins\CampusGeoIP\SystemSettings;
use Piwik\Plugins\CampusGeoIP\tests\Framework\CampusGeoIPIntegrationTestCase;
use Piwik\Plugins\UserCountry\LocationProvider;
use Piwik\Plugins\UserCountry\LocationProvider\DefaultProvider;
use Piwik\Plugins\UserCountry\LocationProvider\DisabledProvider;

/**
 * @group CampusGeoIP
 * @group LocationProviderTest
 * @group Plugins
 */
class LocationProviderTest extends CampusGeoIPIntegrationTestCase
{
    public function test_isAvailable_shouldFollowWhetherDataHasBeenImported(): void
    {
        $provider = new CampusGeoIPLocationProvider();
        $this->assertFalse($provider->isAvailable());

        $this->addStandardData();
        $this->assertTrue($provider->isAvailable());
    }

    public function test_getLocation_shouldReturnTheCampusLocation_forAnAddressInACampusNetwork(): void
    {
        $this->addStandardData();

        $location = (new CampusGeoIPLocationProvider())->getLocation(['ip' => '192.168.10.5']);

        $this->assertSame('Baltimore', $location[LocationProvider::CITY_NAME_KEY]);
        $this->assertSame('us', strtolower($location[LocationProvider::COUNTRY_CODE_KEY]));
        $this->assertSame('md', strtolower($location[LocationProvider::REGION_CODE_KEY]));
        $this->assertSame('NAT', $location[LocationProvider::ISP_KEY]);
        $this->assertSame('HomeNOC', $location[LocationProvider::ORG_KEY]);
        $this->assertEqualsWithDelta(39.254654, (float) $location[LocationProvider::LATITUDE_KEY], 0.001);
        $this->assertEqualsWithDelta(-76.71096, (float) $location[LocationProvider::LONGITUDE_KEY], 0.001);
    }

    public function test_getLocation_shouldDistinguishBetweenCampuses(): void
    {
        $this->addStandardData();
        $provider = new CampusGeoIPLocationProvider();

        $this->assertSame('Baltimore', $provider->getLocation(['ip' => '192.168.10.5'])[LocationProvider::CITY_NAME_KEY]);
        $this->assertSame('Ellicott City', $provider->getLocation(['ip' => '192.168.11.5'])[LocationProvider::CITY_NAME_KEY]);
    }

    public function test_getLocation_shouldReturnNoCityOrCoordinates_whenAddressIsOutsideEveryNetwork(): void
    {
        $this->addStandardData();

        $location = (new CampusGeoIPLocationProvider())->getLocation(['ip' => '203.0.113.9']);

        $this->assertEmpty($location[LocationProvider::CITY_NAME_KEY] ?? null);
        $this->assertEmpty($location[LocationProvider::LATITUDE_KEY] ?? null);
        $this->assertEmpty($location[LocationProvider::LONGITUDE_KEY] ?? null);
    }

    public function test_systemSettings_shouldDefaultFallbackToTheDefaultProvider(): void
    {
        $settings = new SystemSettings();

        $this->assertSame('default', $settings->useFallback->getValue());
    }

    public function test_systemSettings_shouldOfferDefaultButNeverTheCampusProviderItselfAsFallback(): void
    {
        $options = (new SystemSettings())->useFallback->configureField()->availableValues;

        $this->assertArrayHasKey('default', $options);
        $this->assertArrayNotHasKey(CampusGeoIPLocationProvider::ID, $options);
        $this->assertArrayNotHasKey(DisabledProvider::ID, $options);
    }

    public function test_getLocation_shouldReturnNoCity_whenFallbackIsDefaultAndAddressIsUnknown(): void
    {
        $this->addStandardData();
        $settings = new SystemSettings();
        $settings->useFallback->setValue('default');
        $settings->save();

        $location = (new CampusGeoIPLocationProvider())->getLocation(['ip' => '203.0.113.9']);

        $this->assertEmpty($location[LocationProvider::CITY_NAME_KEY] ?? null);
    }

    public function test_deactivate_shouldSwitchBackToTheDefaultProvider_whenCampusProviderIsCurrent(): void
    {
        $this->addStandardData();
        LocationProvider::setCurrentProvider(CampusGeoIPLocationProvider::ID);
        $this->assertSame(CampusGeoIPLocationProvider::ID, LocationProvider::getCurrentProviderId());

        (new CampusGeoIP())->deactivate();

        $this->assertSame(DefaultProvider::ID, LocationProvider::getCurrentProviderId());
    }

    public function test_deactivate_shouldLeaveAnotherCurrentProviderAlone(): void
    {
        LocationProvider::setCurrentProvider(DisabledProvider::ID);

        (new CampusGeoIP())->deactivate();

        $this->assertSame(DisabledProvider::ID, LocationProvider::getCurrentProviderId());
    }
}
