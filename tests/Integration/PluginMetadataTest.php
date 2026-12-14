<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Integration;

use Piwik\Plugins\CampusGeoIP\CampusGeoIP;
use Piwik\Plugins\CampusGeoIP\tests\Framework\CampusGeoIPIntegrationTestCase;

/**
 * @group CampusGeoIP
 * @group PluginMetadataTest
 * @group Plugins
 */
class PluginMetadataTest extends CampusGeoIPIntegrationTestCase
{
    private function getPluginDir(): string
    {
        return dirname(__DIR__, 2);
    }

    private function readPluginJson(): array
    {
        $decoded = json_decode((string) file_get_contents($this->getPluginDir() . '/plugin.json'), true);
        $this->assertIsArray($decoded, 'plugin.json is not valid JSON');

        return $decoded;
    }

    public function test_pluginDirectory_shouldBeNamedLikeThePlugin(): void
    {
        $this->assertSame('CampusGeoIP', basename($this->getPluginDir()));
    }

    public function test_pluginJson_shouldDeclareNameMatchingTheDirectory(): void
    {
        $this->assertSame('CampusGeoIP', $this->readPluginJson()['name']);
    }

    public function test_pluginJson_shouldRequireMatomo6Only(): void
    {
        $require = $this->readPluginJson()['require']['matomo'] ?? '';

        $this->assertMatchesRegularExpression('/^>=6\.\d+\.\d+-b\d+,<7\.0\.0-b1$/', $require);
    }

    public function test_plugin_shouldHaveNoMissingDependenciesOnTheRunningMatomo(): void
    {
        $plugin = new CampusGeoIP();

        $this->assertFalse($plugin->hasMissingDependencies(), (string) $plugin->getMissingDependenciesAsString());
    }

    /**
     * @dataProvider getConfigFileProvider
     */
    public function test_configFiles_shouldReturnArrays(string $file): void
    {
        $this->assertIsArray(include $this->getPluginDir() . '/' . $file);
    }

    public static function getConfigFileProvider(): iterable
    {
        yield 'DI config' => ['config/config.php'];
        yield 'tracker DI config' => ['config/tracker.php'];
    }

    public function test_documentedExampleFile_shouldMatchTheImporterFormat(): void
    {
        $lines = array_filter(explode("\n", str_replace("\r", '', (string) file_get_contents($this->getPluginDir() . '/docs/networks-example.txt'))));
        $lines = array_values($lines);

        $this->assertSame(CampusGeoIP::COLUMN_TEMPLATE, array_shift($lines));
        $this->assertNotEmpty($lines);
        foreach ($lines as $line) {
            $this->assertCount(15, explode(CampusGeoIP::DELIMITER, $line), "Unexpected column count in: $line");
        }
    }
}
