<?php

declare(strict_types=1);

namespace SymPress\Framework\Tests\Cache;

use PHPUnit\Framework\TestCase;
use SymPress\Framework\Console\Command\CacheClearCommand;
use SymPress\Kernel\Kernel\KernelInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Filesystem\Filesystem;

final class CacheClearCommandTest extends TestCase
{
    public function testRecreatedDirectoriesStayPrivateWithAGroupWritableUmask(): void
    {
        $root = sys_get_temp_dir() . '/sympress-cache-clear-' . bin2hex(random_bytes(6));
        $kernel = $this->createStub(KernelInterface::class);
        $kernel->method('getProjectDir')->willReturn($root);
        $kernel->method('getCacheDir')->willReturn($root . '/var/cache/prod');
        $kernel->method('getBuildDir')->willReturn($root . '/var/build/prod');
        $kernel->method('getEnvironment')->willReturn('prod');
        $umask = umask(0002);

        try {
            self::assertSame(Command::SUCCESS, (new CommandTester(new CacheClearCommand($kernel)))->execute([]));

            // The kernel refuses cache directories that other users can write to.
            self::assertSame(0, fileperms($root . '/var/cache/prod') & 0022);
            self::assertSame(0, fileperms($root . '/var/build/prod') & 0022);
        } finally {
            umask($umask);
            (new Filesystem())->remove($root);
        }
    }
}
