<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Integration;

use Piwik\Date;
use Piwik\Plugins\CampusGeoIP\CampusGeoIP;
use Piwik\Plugins\CampusGeoIP\Console;
use Piwik\Plugins\CampusGeoIP\Network;
use Piwik\Plugins\CampusGeoIP\tests\Framework\CampusGeoIPIntegrationTestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * @group CampusGeoIP
 * @group FindMatchTest
 * @group Plugins
 */
class FindMatchTest extends CampusGeoIPIntegrationTestCase
{
    public function test_findMatch_shouldReturnLocationAndNetworkData_forAnAddressInsideANetwork(): void
    {
        $this->addStandardData();

        $match = CampusGeoIP::findMatch('192.168.10.77');

        $this->assertInstanceOf(Network::class, $match);
        $this->assertTrue($match->isValid());
        $this->assertSame('192.168.10.77', $match->ip);
        $this->assertSame('192.168.10.0/24', $match->cidr);
        $this->assertSame('Baltimore', $match->city);
        $this->assertSame('MH', $match->campus);
        $this->assertSame('MD', $match->region);
        $this->assertSame('US', $match->country);
        $this->assertSame('HomeNOC', $match->org);
        $this->assertSame('NAT', $match->provider);
        $this->assertSame('H', $match->building);
        $this->assertSame('Main', $match->floor);
        $this->assertSame('Main House', $match->note);
        $this->assertEqualsWithDelta(39.254654, (float) $match->latitude, 0.0001);
        $this->assertEqualsWithDelta(-76.71096, (float) $match->longitude, 0.0001);
    }

    public function test_findMatch_shouldReturnUnresolvedNetwork_forAnAddressOutsideEveryNetwork(): void
    {
        $this->addStandardData();

        $match = CampusGeoIP::findMatch('203.0.113.9');

        $this->assertFalse($match->isValid());
        $this->assertSame('203.0.113.9', $match->ip);
        $this->assertSame(CampusGeoIP::UNRESOLVED_NOTE, $match->note);
        $this->assertNull($match->city);
    }

    public function test_findMatch_shouldReturnUnresolvedNetwork_whenNothingHasBeenImported(): void
    {
        $this->assertFalse(CampusGeoIP::findMatch('192.168.10.5')->isValid());
    }

    /**
     * @dataProvider getRangeBoundaryProvider
     */
    public function test_findMatch_shouldRespectNetworkBoundaries(string $ip, bool $expectedMatch): void
    {
        $this->addStandardData();

        $this->assertSame($expectedMatch, CampusGeoIP::findMatch($ip)->isValid());
    }

    public static function getRangeBoundaryProvider(): iterable
    {
        yield 'first address of /24' => ['192.168.10.0', true];
        yield 'last address of /24' => ['192.168.10.255', true];
        yield 'address just below the /24' => ['192.168.9.255', false];
        yield 'first address of the neighbouring /24' => ['192.168.11.0', true];
        yield 'address just above the neighbouring /24' => ['192.168.12.0', false];
    }

    public function test_findMatch_shouldPreferTheMostSpecificNetwork_whenNetworksNest(): void
    {
        $this->addLocation('AA', 'Wide City');
        $this->addLocation('BB', 'Narrow City');
        $this->addNetwork('10.0.0.0/8', 'AA');
        $this->addNetwork('10.1.0.0/16', 'BB');

        $this->assertSame('10.1.0.0/16', CampusGeoIP::findMatch('10.1.2.3')->cidr);
        $this->assertSame('Narrow City', CampusGeoIP::findMatch('10.1.2.3')->city);
        $this->assertSame('10.0.0.0/8', CampusGeoIP::findMatch('10.2.0.1')->cidr);
    }

    public function test_findMatch_shouldPreferTheNarrowerNetwork_whenNetworksShareTheSameStartAddress(): void
    {
        $this->addNetwork('172.16.0.0/12', null);
        $this->addNetwork('172.16.0.0/16', null);

        $this->assertSame('172.16.0.0/16', CampusGeoIP::findMatch('172.16.5.5')->cidr);
        $this->assertSame('172.16.0.0/12', CampusGeoIP::findMatch('172.20.0.1')->cidr);
    }

    public function test_findMatch_shouldIgnoreNetworksMarkedAsRemoved(): void
    {
        $this->addLocation('MH', 'Baltimore');
        $this->addNetwork('192.168.10.0/24', 'MH', ['ts_removed' => Date::now()->getDatetime()]);

        $this->assertFalse(CampusGeoIP::findMatch('192.168.10.5')->isValid());
    }

    public function test_findMatch_shouldFallBackToTheWiderNetwork_whenTheNarrowOneIsRemoved(): void
    {
        $this->addNetwork('10.0.0.0/8', null);
        $this->addNetwork('10.1.0.0/16', null, ['ts_removed' => Date::now()->getDatetime()]);

        $this->assertSame('10.0.0.0/8', CampusGeoIP::findMatch('10.1.2.3')->cidr);
    }

    public function test_findMatch_shouldStillMatch_whenTheCampusHasNoLocationRow(): void
    {
        $this->addNetwork('192.168.50.0/24', 'ZZ', ['note' => 'Orphan']);

        $match = CampusGeoIP::findMatch('192.168.50.1');

        $this->assertTrue($match->isValid());
        $this->assertSame('Orphan', $match->note);
        $this->assertNull($match->city);
        $this->assertNull($match->latitude);
    }

    public function test_findMatch_shouldReportDisabledFlag(): void
    {
        $this->addNetwork('172.20.1.32/32', null, ['disabled' => 1]);

        $this->assertEquals(1, CampusGeoIP::findMatch('172.20.1.32')->disabled);
    }

    public function test_findMatch_shouldSupportIpv6Networks(): void
    {
        $this->addNetwork('2001:db8::/32', null);

        $this->assertTrue(CampusGeoIP::findMatch('2001:db8:1::5')->isValid());
        $this->assertFalse(CampusGeoIP::findMatch('2001:db9::1')->isValid());
    }

    public function test_findMatches_shouldReturnOneResultPerAddressInOrder(): void
    {
        $this->addStandardData();

        $results = CampusGeoIP::findMatches(['192.168.11.5', '203.0.113.9', '192.168.10.5']);

        $this->assertCount(3, $results);
        $this->assertSame('192.168.11.0/24', $results[0]->cidr);
        $this->assertFalse($results[1]->isValid());
        $this->assertSame('192.168.10.0/24', $results[2]->cidr);
    }

    public function test_findMatches_shouldAcceptASingleAddressString(): void
    {
        $this->addStandardData();

        $results = CampusGeoIP::findMatches('192.168.10.5');

        $this->assertCount(1, $results);
        $this->assertSame('192.168.10.0/24', $results[0]->cidr);
    }

    public function test_findMatches_shouldReportProgressOnTheConsole(): void
    {
        $this->addStandardData();
        $output = new BufferedOutput();
        $console = new Console();
        $console->setOutput($output);

        CampusGeoIP::findMatches(['192.168.10.5', '192.168.11.5'], $console);

        $text = $output->fetch();
        $this->assertStringContainsString('Processing 1 of 2 matches', $text);
        $this->assertStringContainsString('Processing 2 of 2 matches', $text);
        $this->assertStringContainsString('100%', $text);
    }

    public function test_isPopulated_shouldRequireBothLocationsAndNetworks(): void
    {
        $this->assertFalse(CampusGeoIP::isPopulated(), 'empty tables');

        $this->addLocation('MH', 'Baltimore');
        $this->assertFalse(CampusGeoIP::isPopulated(), 'locations only');

        $this->addNetwork('192.168.10.0/24', 'MH');
        $this->assertTrue(CampusGeoIP::isPopulated(), 'locations and networks');
    }

    public function test_isPopulated_shouldBeFalse_whenOnlyNetworksExist(): void
    {
        $this->addNetwork('192.168.10.0/24', 'MH');

        $this->assertFalse(CampusGeoIP::isPopulated());
    }
}
