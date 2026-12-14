<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\CampusGeoIP\CampusGeoIP;
use Piwik\Plugins\CampusGeoIP\Console;
use ReflectionClass;
use ReflectionMethod;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Only the parts of CampusGeoIP that need neither database nor filesystem; the rest lives in tests/Integration.
 *
 * @group CampusGeoIP
 * @group CampusGeoIPTest
 * @group Plugins
 */
class CampusGeoIPTest extends TestCase
{
    private function makePlugin(): CampusGeoIP
    {
        // No constructor: it loads plugin.json, which is not a unit-test concern.
        return (new ReflectionClass(CampusGeoIP::class))->newInstanceWithoutConstructor();
    }

    private function isFormatValid(string $header): bool
    {
        $method = new ReflectionMethod(CampusGeoIP::class, 'isFormatValid');

        return $method->invoke($this->makePlugin(), $header);
    }

    public function test_isTrackerPlugin_shouldBeTrue_becauseGeolocationRunsDuringTracking(): void
    {
        $this->assertTrue($this->makePlugin()->isTrackerPlugin());
    }

    public function test_tableNames_shouldStayStable(): void
    {
        $this->assertSame('campusgeoip_locations', CampusGeoIP::TBL_LOCATIONS);
        $this->assertSame('campusgeoip_networks', CampusGeoIP::TBL_NETWORKS);
    }

    public function test_columnTemplate_shouldHaveFifteenColumns(): void
    {
        $this->assertCount(15, explode(CampusGeoIP::DELIMITER, CampusGeoIP::COLUMN_TEMPLATE));
    }

    /**
     * The importer reads columns by position; this protects the position map against edits to the header.
     *
     * @dataProvider getColumnMapProvider
     */
    public function test_dataColumnMap_shouldPointAtTheMatchingHeaderColumn(string $key, string $expectedHeaderName): void
    {
        $header = explode(CampusGeoIP::DELIMITER, CampusGeoIP::COLUMN_TEMPLATE);

        $this->assertArrayHasKey($key, CampusGeoIP::DATA_COLUMN_MAP);
        $this->assertSame($expectedHeaderName, $header[CampusGeoIP::DATA_COLUMN_MAP[$key]]);
    }

    public static function getColumnMapProvider(): iterable
    {
        yield 'cidr' => ['cidr', 'NetworkWithCIDR'];
        yield 'note' => ['note', 'NetworkComment'];
        yield 'region' => ['region', 'Region'];
        yield 'campus' => ['campus', 'CampusCode'];
        yield 'building' => ['building', 'BuildingCode'];
        yield 'floor' => ['floor', 'FloorCode'];
        yield 'use' => ['use', 'Use'];
        yield 'disabled' => ['disabled', 'Disabled'];
    }

    public function test_dataColumnMap_shouldCoverExactlyTheImportedColumns(): void
    {
        $this->assertEqualsCanonicalizing(
            ['cidr', 'note', 'region', 'campus', 'building', 'floor', 'use', 'disabled'],
            array_keys(CampusGeoIP::DATA_COLUMN_MAP)
        );
    }

    public function test_isFormatValid_shouldAcceptTheExactTemplate(): void
    {
        $this->assertTrue($this->isFormatValid(CampusGeoIP::COLUMN_TEMPLATE));
    }

    public function test_isFormatValid_shouldIgnoreSurroundingWhitespaceIncludingCarriageReturn(): void
    {
        $this->assertTrue($this->isFormatValid("  " . CampusGeoIP::COLUMN_TEMPLATE . "\r\n"));
    }

    /**
     * @dataProvider getInvalidHeaderProvider
     */
    public function test_isFormatValid_shouldRejectOtherHeaders(string $header): void
    {
        $this->assertFalse($this->isFormatValid($header));
    }

    public static function getInvalidHeaderProvider(): iterable
    {
        yield 'empty' => [''];
        yield 'a data row' => ['|||192.168.10.0/24|||||Main House|MD|MH|H|Main||false'];
        yield 'one column missing' => [substr(CampusGeoIP::COLUMN_TEMPLATE, 0, (int) strrpos(CampusGeoIP::COLUMN_TEMPLATE, '|'))];
        yield 'different case' => [strtolower(CampusGeoIP::COLUMN_TEMPLATE)];
        yield 'wrong delimiter' => [str_replace('|', ',', CampusGeoIP::COLUMN_TEMPLATE)];
    }

    public function test_findMatches_shouldRefuseMoreThanOneThousandAddresses_withoutTouchingTheDatabase(): void
    {
        $result = CampusGeoIP::findMatches(array_fill(0, 1001, '192.168.10.5'));

        $this->assertSame(['Error' => 'Lookup limit is 1000 records. Please retry with a smaller request.'], $result);
    }

    public function test_findMatches_shouldReportTheLimitErrorOnTheConsole(): void
    {
        $output = $this->createMock(OutputInterface::class);
        $output->expects($this->once())
            ->method('writeln')
            ->with($this->stringContains('Lookup limit is 1000 records'));

        $console = new Console();
        $console->setOutput($output);

        CampusGeoIP::findMatches(array_fill(0, 1001, '192.168.10.5'), $console);
    }

    public function test_findMatches_shouldReturnEmptyArray_whenNoAddressesAreGiven(): void
    {
        $this->assertSame([], CampusGeoIP::findMatches([]));
    }
}
