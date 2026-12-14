<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\CampusGeoIP\Network;

/**
 * @group CampusGeoIP
 * @group NetworkTest
 * @group Plugins
 */
class NetworkTest extends TestCase
{
    public function test_constructor_shouldAssignKnownFields(): void
    {
        $network = new Network([
            'ip' => '192.168.10.5',
            'cidr' => '192.168.10.0/24',
            'city' => 'Baltimore',
            'campus' => 'MH',
            'region' => 'MD',
            'country' => 'US',
            'org' => 'HomeNOC',
            'provider' => 'NAT',
            'latitude' => '39.254654',
            'longitude' => '-76.710960',
            'building' => 'H',
            'floor' => 'Main',
            'note' => 'Main House',
            'use' => 'office',
            'disabled' => '0',
            'ts_created' => '2022-11-23 15:02:29',
            'ts_last_edit' => '2022-11-23 15:02:29',
        ]);

        $this->assertSame('192.168.10.5', $network->ip);
        $this->assertSame('192.168.10.0/24', $network->cidr);
        $this->assertSame('Baltimore', $network->city);
        $this->assertSame('MH', $network->campus);
        $this->assertSame('MD', $network->region);
        $this->assertSame('US', $network->country);
        $this->assertSame('HomeNOC', $network->org);
        $this->assertSame('NAT', $network->provider);
        $this->assertSame('39.254654', $network->latitude);
        $this->assertSame('-76.710960', $network->longitude);
        $this->assertSame('H', $network->building);
        $this->assertSame('Main', $network->floor);
        $this->assertSame('Main House', $network->note);
        $this->assertSame('office', $network->use);
        $this->assertSame('0', $network->disabled);
    }

    public function test_constructor_shouldLeaveUnsuppliedFieldsNull(): void
    {
        $network = new Network(['ip' => '10.0.0.1']);

        $this->assertNull($network->cidr);
        $this->assertNull($network->city);
        $this->assertNull($network->latitude);
    }

    public function test_isValid_shouldBeTrue_whenCidrIsPresent(): void
    {
        $this->assertTrue((new Network(['cidr' => '10.0.0.0/8']))->isValid());
    }

    public function test_isValid_shouldBeFalse_whenCidrIsMissing(): void
    {
        $this->assertFalse((new Network())->isValid());
        $this->assertFalse((new Network(['ip' => '10.0.0.1']))->isValid());
    }

    public function test_isValid_shouldBeFalse_forAnUnresolvedLookupResult(): void
    {
        // This is exactly the shape CampusGeoIP::findMatch() builds when nothing matched.
        $this->assertFalse((new Network(['ip' => '203.0.113.9', 'note' => 'Not Found']))->isValid());
    }

    public function test_publicProperties_shouldStayStable_becauseTheApiExposesThem(): void
    {
        // API::getLocationFromIP() casts a Network to an array; these become the API response columns.
        $this->assertSame(
            [
                'ip', 'cidr', 'city', 'campus', 'region', 'country', 'org', 'provider', 'latitude', 'longitude',
                'building', 'floor', 'note', 'use', 'disabled', 'ts_created', 'ts_last_edit',
            ],
            array_keys((array) new Network())
        );
    }
}
