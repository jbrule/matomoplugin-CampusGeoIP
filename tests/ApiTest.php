<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Integration;

use Piwik\API\Request;
use Piwik\DataTable;
use Piwik\NoAccessException;
use Piwik\Plugins\CampusGeoIP\API;
use Piwik\Plugins\CampusGeoIP\tests\Framework\CampusGeoIPIntegrationTestCase;
use Piwik\Tests\Framework\Mock\FakeAccess;

/**
 * @group CampusGeoIP
 * @group ApiTest
 * @group Plugins
 */
class ApiTest extends CampusGeoIPIntegrationTestCase
{
    public function tearDown(): void
    {
        FakeAccess::$superUser = true;
        FakeAccess::$idSitesView = [];
        FakeAccess::$idSitesAdmin = [];

        parent::tearDown();
    }

    public function test_getLocationFromIP_shouldReturnOneRowPerAddress(): void
    {
        $this->addStandardData();

        $table = API::getInstance()->getLocationFromIP('192.168.10.5,203.0.113.9');

        $this->assertInstanceOf(DataTable::class, $table);
        $this->assertSame(2, $table->getRowsCount());

        $rows = $table->getRows();
        $this->assertSame('192.168.10.5', $rows[0]->getColumn('ip'));
        $this->assertSame('192.168.10.0/24', $rows[0]->getColumn('cidr'));
        $this->assertSame('Baltimore', $rows[0]->getColumn('city'));
        $this->assertSame('MH', $rows[0]->getColumn('campus'));

        $this->assertSame('203.0.113.9', $rows[1]->getColumn('ip'));
        $this->assertSame('Not Found', $rows[1]->getColumn('note'));
        $this->assertEmpty($rows[1]->getColumn('city'));
    }

    public function test_getLocationFromIP_shouldAcceptASingleAddress(): void
    {
        $this->addStandardData();

        $table = API::getInstance()->getLocationFromIP('192.168.11.5');

        $this->assertSame(1, $table->getRowsCount());
        $this->assertSame('Ellicott City', $table->getFirstRow()->getColumn('city'));
    }

    public function test_getLocationFromIP_shouldMarkEveryColumnAsNotAggregatable(): void
    {
        $this->addStandardData();

        $table = API::getInstance()->getLocationFromIP('192.168.10.5');

        $aggregation = $table->getMetadata(DataTable::COLUMN_AGGREGATION_OPS_METADATA_NAME);
        $this->assertNotEmpty($aggregation);
        $this->assertSame(['skip'], array_values(array_unique($aggregation)));
        $this->assertArrayHasKey('city', $aggregation);
        $this->assertArrayHasKey('cidr', $aggregation);
    }

    public function test_getLocationFromIP_shouldBeAvailableThroughTheRequestApi(): void
    {
        $this->addStandardData();

        $json = Request::processRequest('CampusGeoIP.getLocationFromIP', [
            'ips' => '192.168.10.5',
            'format' => 'json',
        ]);
        $rows = json_decode($json, true);

        $this->assertIsArray($rows);
        $this->assertSame('Baltimore', $rows[0]['city']);
    }

    public function test_getLocationFromIP_shouldRequireSomeViewAccess(): void
    {
        FakeAccess::$superUser = false;
        FakeAccess::$idSitesView = [];
        FakeAccess::$idSitesAdmin = [];

        $this->expectException(NoAccessException::class);

        API::getInstance()->getLocationFromIP('192.168.10.5');
    }

    public function test_getLocationFromIP_shouldBeAllowedForAUserWithViewAccessToASite(): void
    {
        $this->addStandardData();
        FakeAccess::$superUser = false;
        FakeAccess::$idSitesView = [1];

        $table = API::getInstance()->getLocationFromIP('192.168.10.5');

        $this->assertSame(1, $table->getRowsCount());
    }
}
