<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Integration;

use Piwik\Network\IPUtils;
use Piwik\Plugins\CampusGeoIP\CampusGeoIP;
use Piwik\Plugins\CampusGeoIP\tests\Framework\CampusGeoIPIntegrationTestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * @group CampusGeoIP
 * @group ResolveNetworkRangesTest
 * @group Plugins
 */
class ResolveNetworkRangesTest extends CampusGeoIPIntegrationTestCase
{
    private function resolve(): string
    {
        $output = new BufferedOutput();
        $plugin = new CampusGeoIP();
        $plugin->setOutput($output);
        $plugin->resolveNetworkRanges();

        return $output->fetch();
    }

    private function addRangelessNetwork(string $cidr): void
    {
        $this->addNetwork($cidr, 'MH', ['network_start' => null, 'network_end' => null]);
    }

    public function test_resolve_shouldFillInRangesForNetworksThatOnlyHaveACidr(): void
    {
        $this->addRangelessNetwork('192.168.10.0/24');
        $this->addRangelessNetwork('10.0.0.0/8');

        $this->resolve();

        foreach (['192.168.10.0/24', '10.0.0.0/8'] as $cidr) {
            [$start, $end] = IPUtils::getIPRangeBounds($cidr);
            $row = $this->getNetworkRow($cidr);
            $this->assertSame(bin2hex($start), bin2hex($row['network_start']), "start of $cidr");
            $this->assertSame(bin2hex($end), bin2hex($row['network_end']), "end of $cidr");
        }
    }

    public function test_resolve_shouldMakeTheNetworkMatchable(): void
    {
        $this->addLocation('MH', 'Baltimore');
        $this->addRangelessNetwork('192.168.10.0/24');
        $this->assertFalse(CampusGeoIP::findMatch('192.168.10.5')->isValid(), 'not matchable before resolving');

        $this->resolve();

        $this->assertTrue(CampusGeoIP::findMatch('192.168.10.5')->isValid());
    }

    public function test_resolve_shouldReportEachResolvedNetwork(): void
    {
        $this->addRangelessNetwork('192.168.10.0/24');

        $this->assertStringContainsString('Resolved ranges for 192.168.10.0/24', $this->resolve());
    }

    public function test_resolve_shouldLeaveNetworksThatAlreadyHaveRangesUntouched(): void
    {
        $this->addNetwork('192.168.10.0/24', 'MH');
        $before = $this->getNetworkRow('192.168.10.0/24');

        $text = $this->resolve();

        $this->assertSame($before, $this->getNetworkRow('192.168.10.0/24'));
        $this->assertStringNotContainsString('Resolved ranges for', $text);
    }

    public function test_resolve_shouldDoNothing_whenThereAreNoNetworks(): void
    {
        $this->assertStringNotContainsString('Resolved ranges for', $this->resolve());
        $this->assertSame(0, $this->countNetworks());
    }
}
