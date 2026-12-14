<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Integration;

use Piwik\Plugins\CampusGeoIP\Commands\GeoLocate;
use Piwik\Plugins\CampusGeoIP\Commands\ResolveNetworkRanges;
use Piwik\Plugins\CampusGeoIP\Commands\TestAgainstVisitLog;
use Piwik\Plugins\CampusGeoIP\Commands\UpdateNetworks;
use Piwik\Plugins\CampusGeoIP\tests\Framework\CampusGeoIPIntegrationTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @group CampusGeoIP
 * @group CommandsTest
 * @group Plugins
 */
class CommandsTest extends CampusGeoIPIntegrationTestCase
{
    /**
     * @dataProvider getCommandNameProvider
     */
    public function test_commands_shouldBeNamedAndDescribed(string $class, string $expectedName): void
    {
        $command = new $class();

        $this->assertSame($expectedName, $command->getName());
        $this->assertNotEmpty($command->getDescription());
    }

    public static function getCommandNameProvider(): iterable
    {
        yield 'geolocate' => [GeoLocate::class, 'campusgeoip:geolocate'];
        yield 'update-networks' => [UpdateNetworks::class, 'campusgeoip:update-networks'];
        yield 'resolve-network-ranges' => [ResolveNetworkRanges::class, 'campusgeoip:resolve-network-ranges'];
        yield 'test-against-visit-log' => [TestAgainstVisitLog::class, 'campusgeoip:test-against-visit-log'];
    }

    public function test_geolocate_shouldPrintTheMatchForASingleAddress(): void
    {
        $this->addStandardData();
        $tester = new CommandTester(new GeoLocate());

        $tester->execute(['ipaddresses' => '192.168.10.5']);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('[cidr] => 192.168.10.0/24', $tester->getDisplay());
        $this->assertStringContainsString('[city] => Baltimore', $tester->getDisplay());
    }

    public function test_geolocate_shouldPrintAMatchPerAddress_forACommaSeparatedList(): void
    {
        $this->addStandardData();
        $tester = new CommandTester(new GeoLocate());

        $tester->execute(['ipaddresses' => '192.168.10.5,203.0.113.9']);

        $display = $tester->getDisplay();
        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('[city] => Baltimore', $display);
        $this->assertStringContainsString('[note] => Not Found', $display);
    }

    public function test_updateNetworks_shouldImportTheGivenFile(): void
    {
        $path = $this->writeImportFile([
            self::importRow('10.10.0.0/16', 'Cmd test', 'MD', 'CT'),
        ]);
        $tester = new CommandTester(new UpdateNetworks());

        $tester->execute(['import-location' => $path]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Importing From: ' . $path, $tester->getDisplay());
        $this->assertSame('Cmd test', $this->getNetworkRow('10.10.0.0/16')['note']);
    }

    public function test_resolveNetworkRanges_shouldResolveRanges(): void
    {
        $this->addNetwork('192.168.10.0/24', 'MH', ['network_start' => null, 'network_end' => null]);
        $tester = new CommandTester(new ResolveNetworkRanges());

        $tester->execute([]);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('Resolved ranges for 192.168.10.0/24', $tester->getDisplay());
        $this->assertNotNull($this->getNetworkRow('192.168.10.0/24')['network_start']);
    }

    public function test_testAgainstVisitLog_shouldRunOnAnEmptyVisitLog(): void
    {
        $tester = new CommandTester(new TestAgainstVisitLog());

        $tester->execute(['limit' => '5']);

        $this->assertSame(0, $tester->getStatusCode());
        $this->assertStringContainsString('--Unresolved IPs--', $tester->getDisplay());
    }
}
