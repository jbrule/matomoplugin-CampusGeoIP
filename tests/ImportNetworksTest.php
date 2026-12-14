<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Integration;

use Piwik\Plugins\CampusGeoIP\CampusGeoIP;
use Piwik\Plugins\CampusGeoIP\tests\Framework\CampusGeoIPIntegrationTestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests CampusGeoIP::importNetworksFromSource() with local files. (The URL branch needs network access and is
 * deliberately not covered here.)
 *
 * @group CampusGeoIP
 * @group ImportNetworksTest
 * @group Plugins
 */
class ImportNetworksTest extends CampusGeoIPIntegrationTestCase
{
    /** @var BufferedOutput */
    private $output;

    /** @var CampusGeoIP */
    private $plugin;

    public function setUp(): void
    {
        parent::setUp();

        $this->output = new BufferedOutput();
        $this->plugin = new CampusGeoIP();
        $this->plugin->setOutput($this->output);
    }

    private function import(string $path): string
    {
        $this->plugin->importNetworksFromSource($path);

        return $this->output->fetch();
    }

    private function getExampleFile(): string
    {
        // tests/Integration -> tests -> plugin root
        return dirname(__DIR__, 2) . '/docs/networks-example.txt';
    }

    public function test_import_shouldInsertEveryRowOfTheDocumentedExampleFile(): void
    {
        $this->import($this->getExampleFile());

        $this->assertSame(6, $this->countNetworks());

        $row = $this->getNetworkRow('192.168.10.0/24');
        $this->assertSame('Main House', $row['note']);
        $this->assertSame('MD', $row['region']);
        $this->assertSame('MH', $row['campus']);
        $this->assertSame('H', $row['building']);
        $this->assertSame('Main', $row['floor']);
        $this->assertNull($row['use']);
        $this->assertNull($row['ts_removed']);
        $this->assertNotNull($row['network_start']);
        $this->assertNotNull($row['network_end']);
        $this->assertNotSame('0000-00-00 00:00:00', $row['ts_last_edit']);
    }

    public function test_import_shouldParseTheDisabledColumn(): void
    {
        $this->import($this->getExampleFile());

        $this->assertEquals(0, $this->getNetworkRow('172.20.1.30/32')['disabled']);
        $this->assertEquals(1, $this->getNetworkRow('172.20.1.32/32')['disabled']);
    }

    public function test_import_shouldMakeImportedNetworksMatchable(): void
    {
        $this->addLocation('MH', 'Baltimore');
        $this->import($this->getExampleFile());

        $match = CampusGeoIP::findMatch('192.168.10.99');

        $this->assertTrue($match->isValid());
        $this->assertSame('Baltimore', $match->city);
        $this->assertSame('Main House', $match->note);
    }

    public function test_import_shouldParseDisabledCaseInsensitively(): void
    {
        $path = $this->writeImportFile([
            self::importRow('10.0.1.0/24', 'a', 'MD', 'AA', '', '', '', 'TRUE'),
            self::importRow('10.0.2.0/24', 'b', 'MD', 'AA', '', '', '', 'True'),
            self::importRow('10.0.3.0/24', 'c', 'MD', 'AA', '', '', '', 'false'),
        ]);

        $this->import($path);

        $this->assertEquals(1, $this->getNetworkRow('10.0.1.0/24')['disabled']);
        $this->assertEquals(1, $this->getNetworkRow('10.0.2.0/24')['disabled']);
        $this->assertEquals(0, $this->getNetworkRow('10.0.3.0/24')['disabled']);
    }

    public function test_import_shouldTreatAnEmptyDisabledColumnAsEnabled(): void
    {
        // Also guards the PHP 8.1 deprecation "strtolower(): Passing null" in the importer.
        $path = $this->writeImportFile([self::importRow('10.0.1.0/24', 'a', 'MD', 'AA', '', '', '', '')]);

        $this->import($path);

        $this->assertEquals(0, $this->getNetworkRow('10.0.1.0/24')['disabled']);
    }

    public function test_import_shouldStoreNullForEmptyOptionalColumns(): void
    {
        $path = $this->writeImportFile([self::importRow('10.0.1.0/24', '', 'MD', '', '', '', '', 'false')]);

        $this->import($path);

        $row = $this->getNetworkRow('10.0.1.0/24');
        $this->assertNull($row['note']);
        $this->assertNull($row['campus']);
        $this->assertNull($row['building']);
        $this->assertNull($row['floor']);
        $this->assertNull($row['use']);
    }

    public function test_import_shouldBeIdempotent(): void
    {
        $this->import($this->getExampleFile());
        $this->import($this->getExampleFile());

        $this->assertSame(6, $this->countNetworks());
        $this->assertNull($this->getNetworkRow('192.168.10.0/24')['ts_removed']);
    }

    public function test_import_shouldUpdateExistingNetworksInPlace(): void
    {
        $this->addNetwork('192.168.10.0/24', 'XX', ['note' => 'Old note', 'region' => 'ZZ']);

        $this->import($this->getExampleFile());

        $row = $this->getNetworkRow('192.168.10.0/24');
        $this->assertSame('Main House', $row['note']);
        $this->assertSame('MH', $row['campus']);
        $this->assertSame('MD', $row['region']);
        $this->assertSame(6, $this->countNetworks());
    }

    public function test_import_shouldMarkNetworksMissingFromTheFileAsRemoved(): void
    {
        // An old network that the new file no longer lists. (Old timestamp: removal compares at one-second resolution.)
        $this->addNetwork('203.0.113.0/24', null, ['ts_last_edit' => '2020-01-01 00:00:00']);

        $text = $this->import($this->getExampleFile());

        $this->assertNotNull($this->getNetworkRow('203.0.113.0/24')['ts_removed']);
        $this->assertStringContainsString('1 Networks were marked as removed', $text);
        $this->assertNull($this->getNetworkRow('192.168.10.0/24')['ts_removed']);
        $this->assertFalse(CampusGeoIP::findMatch('203.0.113.5')->isValid());
    }

    public function test_import_shouldRestoreAPreviouslyRemovedNetworkThatIsListedAgain(): void
    {
        $this->addNetwork('192.168.10.0/24', 'MH', [
            'ts_last_edit' => '2020-01-01 00:00:00',
            'ts_removed' => '2020-06-01 00:00:00',
        ]);

        $this->import($this->getExampleFile());

        $this->assertNull($this->getNetworkRow('192.168.10.0/24')['ts_removed']);
        $this->assertTrue(CampusGeoIP::findMatch('192.168.10.5')->isValid());
    }

    public function test_import_shouldListCampusesThatHaveNoLocation(): void
    {
        $this->addLocation('MH', 'Baltimore');
        $this->addLocation('TH', 'Baltimore');

        $text = $this->import($this->getExampleFile());

        // File order of the remaining campus codes; "HO" appears three times in the file but is listed once.
        $this->assertStringContainsString(
            'Locations could not be found for the following campuses' . PHP_EOL . 'LH' . PHP_EOL . 'HO',
            $text
        );
    }

    public function test_import_shouldReportProgress(): void
    {
        $text = $this->import($this->getExampleFile());

        $this->assertStringContainsString('Detected Local File Exists. Attempting Import...', $text);
        $this->assertStringContainsString('Processing 6 of 6 networks', $text);
        $this->assertStringContainsString('100%', $text);
        $this->assertStringContainsString('--Finding missing locations--', $text);
        $this->assertStringContainsString('--Flagging removed networks--', $text);
    }

    public function test_import_shouldRejectAFileWithAnUnexpectedHeader_andChangeNothing(): void
    {
        $this->addNetwork('203.0.113.0/24', null, ['ts_last_edit' => '2020-01-01 00:00:00']);
        $path = $this->writeImportFile([self::importRow('10.0.1.0/24', 'a', 'MD', 'AA')], PHP_EOL, 'not|the|expected|header');

        $text = $this->import($path);

        $this->assertStringContainsString('File format is invalid', $text);
        $this->assertSame(1, $this->countNetworks());
        $this->assertNull($this->getNetworkRow('203.0.113.0/24')['ts_removed'], 'existing data must be left alone');
    }

    public function test_import_shouldRejectAnEmptyFile(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'campusgeoip');
        file_put_contents($path, '');

        try {
            $text = $this->import($path);
        } finally {
            unlink($path);
        }

        $this->assertStringContainsString('File Appears to be empty', $text);
        $this->assertSame(0, $this->countNetworks());
    }

    public function test_import_shouldRejectALocationThatIsNeitherAFileNorAUrl(): void
    {
        $text = $this->import('/definitely/not/an/existing/networks-file.txt');

        $this->assertStringContainsString('Provided location failed to validate', $text);
        $this->assertSame(0, $this->countNetworks());
    }
}
