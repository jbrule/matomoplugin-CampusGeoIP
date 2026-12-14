<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Integration;

use Piwik\Common;
use Piwik\Db;
use Piwik\Network\IPUtils;
use Piwik\Plugins\CampusGeoIP\CampusGeoIP;
use Piwik\Plugins\CampusGeoIP\tests\Framework\CampusGeoIPIntegrationTestCase;

/**
 * @group CampusGeoIP
 * @group InstallTest
 * @group Plugins
 */
class InstallTest extends CampusGeoIPIntegrationTestCase
{
    private function tableExists(string $tableWithoutPrefix): bool
    {
        // The prefixed name only contains [A-Za-z0-9_], so inlining it is safe.
        $rows = Db::fetchAll("SHOW TABLES LIKE '" . Common::prefixTable($tableWithoutPrefix) . "'");

        return count($rows) === 1;
    }

    private function getColumns(string $tableWithoutPrefix): array
    {
        return array_column(Db::fetchAll('SHOW COLUMNS FROM ' . Common::prefixTable($tableWithoutPrefix)), 'Field');
    }

    public function test_install_shouldHaveCreatedBothTables(): void
    {
        $this->assertTrue($this->tableExists(CampusGeoIP::TBL_LOCATIONS));
        $this->assertTrue($this->tableExists(CampusGeoIP::TBL_NETWORKS));
    }

    public function test_install_shouldCreateTheExpectedLocationColumns(): void
    {
        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'city', 'campus', 'region', 'country', 'org', 'provider', 'latitude', 'longitude', 'ts_created', 'ts_last_edit'],
            $this->getColumns(CampusGeoIP::TBL_LOCATIONS)
        );
    }

    public function test_install_shouldCreateTheExpectedNetworkColumns(): void
    {
        $this->assertEqualsCanonicalizing(
            [
                'cidr', 'campus', 'region', 'building', 'floor', 'note', 'network_start', 'network_end',
                'use', 'disabled', 'ts_created', 'ts_last_edit', 'ts_removed',
            ],
            $this->getColumns(CampusGeoIP::TBL_NETWORKS)
        );
    }

    public function test_install_shouldEnforceUniqueCidr(): void
    {
        $this->addNetwork('192.168.10.0/24', 'MH');

        $this->expectException(\Exception::class);

        // Same cidr, different range columns: only the cidr unique key can reject it.
        $this->addNetwork('192.168.10.0/24', 'MH', ['network_start' => "\x01\x02\x03\x04", 'network_end' => "\x01\x02\x03\x05"]);
    }

    public function test_install_shouldEnforceUniqueNetworkRange(): void
    {
        $this->addNetwork('192.168.10.0/24', 'MH');
        [$start, $end] = IPUtils::getIPRangeBounds('192.168.10.0/24');

        $this->expectException(\Exception::class);

        // Different cidr text, identical start/end: only the (network_start, network_end) unique key can reject it.
        $this->addNetwork('10.99.0.0/24', 'MH', ['network_start' => $start, 'network_end' => $end]);
    }

    public function test_install_shouldBeIdempotent(): void
    {
        (new CampusGeoIP())->install();

        $this->assertTrue($this->tableExists(CampusGeoIP::TBL_NETWORKS));
    }

    public function test_uninstall_shouldDropBothTables(): void
    {
        $plugin = new CampusGeoIP();

        try {
            $plugin->uninstall();

            $this->assertFalse($this->tableExists(CampusGeoIP::TBL_LOCATIONS));
            $this->assertFalse($this->tableExists(CampusGeoIP::TBL_NETWORKS));
        } finally {
            // Leave the schema as the other tests expect it.
            $plugin->install();
        }
    }
}
