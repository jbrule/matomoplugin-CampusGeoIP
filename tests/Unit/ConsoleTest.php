<?php

namespace Piwik\Plugins\CampusGeoIP\tests\Unit;

use PHPUnit\Framework\TestCase;
use Piwik\Plugins\CampusGeoIP\Console;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @group CampusGeoIP
 * @group ConsoleTest
 * @group Plugins
 */
class ConsoleTest extends TestCase
{
    public function test_write_shouldDoNothing_whenNoOutputWasSet(): void
    {
        $this->expectNotToPerformAssertions();

        $console = new Console();
        $console->write('ignored');
        $console->write(['also' => 'ignored'], false);
    }

    public function test_write_shouldWriteLineWithLeadingNewline_byDefault(): void
    {
        $output = $this->createMock(OutputInterface::class);
        $output->expects($this->once())->method('writeln')->with(PHP_EOL . 'hello');
        $output->expects($this->never())->method('write');

        $console = new Console();
        $console->setOutput($output);
        $console->write('hello');
    }

    public function test_write_shouldWriteWithoutNewline_whenRequested(): void
    {
        $output = $this->createMock(OutputInterface::class);
        $output->expects($this->once())->method('write')->with('progress');
        $output->expects($this->never())->method('writeln');

        $console = new Console();
        $console->setOutput($output);
        $console->write('progress', false);
    }

    public function test_write_shouldPrintNonStringMessagesWithPrintR(): void
    {
        $message = ['Error' => 'something'];

        $output = $this->createMock(OutputInterface::class);
        $output->expects($this->once())->method('writeln')->with(PHP_EOL . print_r($message, true));

        $console = new Console();
        $console->setOutput($output);
        $console->write($message);
    }

    public function test_write_shouldPrintNonStringMessagesWithPrintR_whenNoNewlineRequested(): void
    {
        $message = [1, 2];

        $output = $this->createMock(OutputInterface::class);
        $output->expects($this->once())->method('write')->with(print_r($message, true));

        $console = new Console();
        $console->setOutput($output);
        $console->write($message, false);
    }
}
