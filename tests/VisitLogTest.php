<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Integration;

use Piwik\Common;
use Piwik\Db;
use Piwik\Network\IPUtils;
use Piwik\Plugins\CampusGeoIP\CampusGeoIP;
use Piwik\Plugins\CampusGeoIP\tests\Framework\CampusGeoIPIntegrationTestCase;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Tests CampusGeoIP::testAgainstVisitLog(). Visits are inserted directly with only the columns the method reads;
 * Matomo's DB connection runs in a non-strict sql_mode, so the remaining NOT NULL columns get implicit defaults.
 *
 * @group CampusGeoIP
 * @group VisitLogTest
 * @group Plugins
 */
class VisitLogTest extends CampusGeoIPIntegrationTestCase
{
    private function addVisitFromIp(string $ip): void
    {
        Db::query(
            'INSERT INTO ' . Common::prefixTable('log_visit') . ' (idsite, idvisitor, location_ip) VALUES (?, ?, ?)',
            [1, random_bytes(8), IPUtils::stringToBinaryIP($ip)]
        );
    }

    private function runVisitLogCheck(int $limit): string
    {
        $output = new BufferedOutput();
        $plugin = new CampusGeoIP();
        $plugin->setOutput($output);
        $plugin->testAgainstVisitLog($limit);

        return $output->fetch();
    }

    public function test_testAgainstVisitLog_shouldLocateIpsFoundInTheVisitLog(): void
    {
        $this->addStandardData();
        $this->addVisitFromIp('192.168.10.5');

        $text = $this->runVisitLogCheck(10);

        $this->assertStringContainsString('Getting Test IPs from visitor log', $text);
        $this->assertStringContainsString('[ip] => 192.168.10.5', $text);
        $this->assertStringContainsString('[cidr] => 192.168.10.0/24', $text);
        $this->assertStringContainsString('[city] => Baltimore', $text);
    }

    public function test_testAgainstVisitLog_shouldListUnresolvedIps(): void
    {
        $this->addStandardData();
        $this->addVisitFromIp('192.168.10.5');
        $this->addVisitFromIp('203.0.113.9');

        $text = $this->runVisitLogCheck(10);

        $this->assertStringContainsString('--Unresolved IPs--' . PHP_EOL . '203.0.113.9', $text);
        $this->assertStringNotContainsString('--Unresolved IPs--' . PHP_EOL . '192.168.10.5', $text);
    }

    public function test_testAgainstVisitLog_shouldReportNothingUnresolved_whenEveryIpMatches(): void
    {
        $this->addStandardData();
        $this->addVisitFromIp('192.168.11.7');

        $text = $this->runVisitLogCheck(10);

        $this->assertMatchesRegularExpression('/--Unresolved IPs--\R*\s*$/', $text);
    }

    public function test_testAgainstVisitLog_shouldNotExceedTheRequestedLimit(): void
    {
        $this->addStandardData();
        foreach (['192.168.10.1', '192.168.10.2', '192.168.10.3', '192.168.10.4'] as $ip) {
            $this->addVisitFromIp($ip);
        }

        $text = $this->runVisitLogCheck(2);

        $this->assertSame(2, substr_count($text, '[ip] =>'));
    }

    public function test_testAgainstVisitLog_shouldHandleAnEmptyVisitLog(): void
    {
        $this->addStandardData();

        $text = $this->runVisitLogCheck(5);

        $this->assertStringContainsString('--Unresolved IPs--', $text);
        $this->assertStringNotContainsString('[ip] =>', $text);
    }
}
