<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Framework;

use Piwik\Common;
use Piwik\Date;
use Piwik\Db;
use Piwik\Network\IPUtils;
use Piwik\Plugins\CampusGeoIP\CampusGeoIP;
use Piwik\Plugins\UserCountry\LocationProvider;
use Piwik\Tests\Framework\TestCase\IntegrationTestCase;
use ReflectionException;
use ReflectionProperty;

/**
 * Shared helpers. The plugin's tables are created by CampusGeoIP::install() when the plugin is loaded for the
 * test and are emptied between tests by IntegrationTestCase.
 */
abstract class CampusGeoIPIntegrationTestCase extends IntegrationTestCase
{
    public function setUp(): void
    {
        parent::setUp();

        $this->resetLocationProviderCache();
    }

    /**
     * LocationProvider memoises the list of providers for the whole PHP process. Reset it so the
     * CampusGeoIP provider is always discoverable, whatever ran before. (Best effort: ignored if the
     * property does not exist in the running Matomo version.)
     */
    protected function resetLocationProviderCache(): void
    {
        try {
            $property = new ReflectionProperty(LocationProvider::class, 'providers');
            $property->setValue(null, null);
        } catch (ReflectionException $e) {
            // nothing to reset
        }
    }

    protected function addLocation(
        string $campus,
        string $city,
        float $latitude = 39.254654,
        float $longitude = -76.71096,
        string $region = 'MD',
        string $country = 'US',
        string $org = 'HomeNOC',
        string $provider = 'NAT'
    ): void {
        $now = Date::now()->getDatetime();
        $fields = [
            'name' => $city . ' ' . $campus,
            'city' => $city,
            'campus' => $campus,
            'region' => $region,
            'country' => $country,
            'org' => $org,
            'provider' => $provider,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'ts_created' => $now,
            'ts_last_edit' => $now,
        ];

        $this->insert(CampusGeoIP::TBL_LOCATIONS, $fields);
    }

    /**
     * @param array $overrides column => value, applied last (use e.g. ['network_start' => null, 'network_end' => null]
     *                         to create a row whose ranges still need resolving)
     */
    protected function addNetwork(string $cidr, ?string $campus, array $overrides = []): void
    {
        $now = Date::now()->getDatetime();
        [$start, $end] = IPUtils::getIPRangeBounds($cidr);

        $fields = array_merge([
            'cidr' => $cidr,
            'campus' => $campus,
            'region' => 'MD',
            'building' => null,
            'floor' => null,
            'note' => null,
            'network_start' => $start,
            'network_end' => $end,
            'use' => null,
            'disabled' => 0,
            'ts_created' => $now,
            'ts_last_edit' => $now,
            'ts_removed' => null,
        ], $overrides);

        $this->insert(CampusGeoIP::TBL_NETWORKS, $fields);
    }

    /**
     * Two campuses and their networks, mirroring docs/location-test-data.sql and docs/networks-example.txt.
     */
    protected function addStandardData(): void
    {
        $this->addLocation('MH', 'Baltimore', 39.254654, -76.71096);
        $this->addLocation('LH', 'Ellicott City', 39.427048, -76.88323);

        $this->addNetwork('192.168.10.0/24', 'MH', ['building' => 'H', 'floor' => 'Main', 'note' => 'Main House']);
        $this->addNetwork('192.168.11.0/24', 'LH', ['building' => 'H', 'floor' => 'Main', 'note' => 'Lake House']);
    }

    protected function getNetworkRow(string $cidr): ?array
    {
        $row = Db::fetchRow(
            'SELECT * FROM ' . Common::prefixTable(CampusGeoIP::TBL_NETWORKS) . ' WHERE cidr = ?',
            [$cidr]
        );

        return $row ?: null;
    }

    protected function countNetworks(): int
    {
        return (int) Db::fetchOne('SELECT COUNT(*) FROM ' . Common::prefixTable(CampusGeoIP::TBL_NETWORKS));
    }

    /**
     * One import-file data row. Positions follow CampusGeoIP::COLUMN_TEMPLATE (15 columns, only 8 are read).
     */
    protected static function importRow(
        string $cidr,
        string $note,
        string $region,
        string $campus,
        string $building = '',
        string $floor = '',
        string $use = '',
        string $disabled = 'false'
    ): string {
        return implode('|', ['', '', '', $cidr, '', '', '', '', $note, $region, $campus, $building, $floor, $use, $disabled]);
    }

    /**
     * Writes an import file and returns its path. $eol defaults to PHP_EOL, which is what the importer splits on.
     */
    protected function writeImportFile(array $dataRows, string $eol = PHP_EOL, ?string $header = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'campusgeoip');
        $this->tempFiles[] = $path;
        file_put_contents($path, implode($eol, array_merge([$header ?? CampusGeoIP::COLUMN_TEMPLATE], $dataRows)) . $eol);

        return $path;
    }

    /** @var string[] */
    private $tempFiles = [];

    public function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->tempFiles = [];

        parent::tearDown();
    }

    private function insert(string $tableWithoutPrefix, array $fields): void
    {
        $columns = '`' . implode('`,`', array_keys($fields)) . '`';

        Db::query(
            'INSERT INTO ' . Common::prefixTable($tableWithoutPrefix)
                . " ($columns) VALUES (" . Common::getSqlStringFieldsArray($fields) . ')',
            array_values($fields)
        );
    }
}
