<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Integration;

use Piwik\Plugins\CampusGeoIP\CampusGeoIP;
use Piwik\Plugins\CampusGeoIP\tests\Framework\CampusGeoIPIntegrationTestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Asserts INTENDED behaviour for defects found while reading the source; expected to FAIL on the current code
 * (exclude with --exclude-group KnownIssues for a green run).
 *
 *  1. Windows (CRLF) files: the importer splits on PHP_EOL, so on Linux each line keeps a trailing "\r". The last
 *     column ("Disabled") then reads "true\r", which is not === "true", and disabled networks import as enabled.
 *  2. A blank line inside the file: array_filter() keeps the original array keys, but the import loop walks
 *     1..count, so the row after the gap is skipped (and an "undefined array key" warning is raised).
 *  3. Database errors during import: the code catches `Exception` without importing it, so inside the plugin
 *     namespace it resolves to Piwik\Plugins\CampusGeoIP\Exception and never matches. In addition, the catch body
 *     calls `$err.getMessage()` (string concatenation) instead of `$err->getMessage()`. Instead of logging and
 *     continuing, the whole import aborts with the raw exception.
 *
 * @group CampusGeoIP
 * @group KnownIssues
 * @group Plugins
 */
class KnownIssuesTest extends CampusGeoIPIntegrationTestCase
{
    private function import(string $path, ?BufferedOutput $output = null): string
    {
        $output = $output ?? new BufferedOutput();
        $plugin = new CampusGeoIP();
        $plugin->setOutput($output);
        $plugin->importNetworksFromSource($path);

        return $output->fetch();
    }

    public function test_import_shouldHonourTheDisabledFlag_inFilesWithWindowsLineEndings(): void
    {
        $path = $this->writeImportFile([
            self::importRow('10.0.1.0/24', 'on', 'MD', 'AA', '', '', '', 'false'),
            self::importRow('10.0.2.0/24', 'off', 'MD', 'AA', '', '', '', 'true'),
        ], "\r\n");

        $this->import($path);

        $this->assertEquals(0, $this->getNetworkRow('10.0.1.0/24')['disabled']);
        $this->assertEquals(1, $this->getNetworkRow('10.0.2.0/24')['disabled']);
    }

    public function test_import_shouldImportRowsThatFollowABlankLine(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'campusgeoip');
        file_put_contents($path, implode(PHP_EOL, [
            CampusGeoIP::COLUMN_TEMPLATE,
            self::importRow('10.0.1.0/24', 'first', 'MD', 'AA'),
            '',
            self::importRow('10.0.2.0/24', 'second', 'MD', 'AA'),
        ]) . PHP_EOL);

        try {
            $this->import($path);
        } finally {
            unlink($path);
        }

        $this->assertNotNull($this->getNetworkRow('10.0.1.0/24'), 'row before the blank line');
        $this->assertNotNull($this->getNetworkRow('10.0.2.0/24'), 'row after the blank line');
    }

    public function test_import_shouldLogAndContinue_whenARowCannotBeStored(): void
    {
        // A row without a CIDR cannot be stored (cidr is NOT NULL); its neighbours are fine.
        $path = $this->writeImportFile([
            self::importRow('10.0.1.0/24', 'before', 'MD', 'AA'),
            self::importRow('', 'broken', 'MD', 'AA'),
            self::importRow('10.0.3.0/24', 'after', 'MD', 'AA'),
        ]);

        $text = $this->import($path);

        $this->assertStringContainsString('An error occurred while trying to load the network data.', $text);
        $this->assertNotNull($this->getNetworkRow('10.0.1.0/24'));
        $this->assertNotNull($this->getNetworkRow('10.0.3.0/24'));
    }
}
