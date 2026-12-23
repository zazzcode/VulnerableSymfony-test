<?php

namespace App\Tests\Command;

use App\Tests\AppWebTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

class BlogCommandsTest extends AppWebTestCase
{
    public function testInitStopsWhenTheDatabaseIsNotEmpty(): void
    {
        $tester = $this->command('blog:init');
        $tester->setInputs(['no']);

        self::assertSame(1, $tester->execute(['count' => 3]));
        self::assertStringContainsString('Operation aborted.', $tester->getDisplay());
        self::assertSame(2, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM post'));
    }

    public function testInitReplacesTheContentAfterConfirmation(): void
    {
        $tester = $this->command('blog:init');
        $tester->setInputs(['yes']);

        self::assertSame(0, $tester->execute(['count' => 3]));
        self::assertSame(3, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM post'));
        self::assertSame(
            ['admin@admin.com', 'user@user.com'],
            $this->db()->fetchFirstColumn('SELECT email FROM user ORDER BY email')
        );
    }

    public function testClearEmptiesTheDatabase(): void
    {
        self::assertSame(0, $this->command('blog:clear')->execute(['force' => '1']));
        foreach (['user', 'post', 'comment'] as $table) {
            self::assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM '.$table));
        }
    }

    public function testQueueStatisticsUsedByTheCronJob(): void
    {
        $tester = $this->command('messenger:stats');

        self::assertSame(0, $tester->execute([]));
        self::assertMatchesRegularExpression('/async\s+0/', $tester->getDisplay());
    }

    private function command(string $name): CommandTester
    {
        return new CommandTester((new Application(static::$kernel))->find($name));
    }
}
