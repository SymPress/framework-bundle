<?php

declare(strict_types=1);

namespace SymPress\Framework\Tests\ObjectCache;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use SymPress\Framework\ObjectCache\ObjectCacheProxy;

/** WordPress loads its own object cache when the drop-in defines no wp_cache_init(). */
final class ObjectCacheDropInTest extends TestCase
{
    /** @param array<string, string> $environment */
    #[DataProvider('unavailableBackends')]
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testLeavesTheCacheToWordPressWithoutPersistentBackend(array $environment): void
    {
        ini_set('error_log', '/dev/null');
        $_ENV = $environment + $_ENV;

        require dirname(__DIR__, 2) . '/inc/object-cache-functions.php';

        self::assertFalse(function_exists('wp_cache_init'));
        self::assertFalse(function_exists('wp_cache_get'));
        self::assertArrayNotHasKey('wp_object_cache', $GLOBALS);
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function unavailableBackends(): iterable
    {
        $secret = str_repeat('s', 32);

        yield 'no driver configured' => [['APP_SECRET' => $secret]];
        yield 'request-local driver' => [['APP_SECRET' => $secret, 'SYMPRESS_CACHE_DRIVER' => 'array']];
        yield 'disabled cache' => [['APP_SECRET' => $secret, 'SYMPRESS_CACHE_DRIVER' => 'null']];
        yield 'missing secret' => [['APP_SECRET' => '', 'SYMPRESS_CACHE_DRIVER' => 'filesystem']];
        yield 'unreachable server' => [['APP_SECRET' => $secret, 'SYMPRESS_CACHE_DRIVER' => 'redis', 'SYMPRESS_CACHE_DSN' => 'redis://127.0.0.1:1']];
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testTakesOverTheCacheWithPersistentBackend(): void
    {
        $directory = sys_get_temp_dir() . '/sympress-drop-in-' . bin2hex(random_bytes(6));
        $_ENV = [
            'APP_SECRET' => str_repeat('s', 32),
            'SYMPRESS_CACHE_DRIVER' => 'filesystem',
            'SYMPRESS_CACHE_DRIVER_ARGS' => (string) json_encode(['directory' => $directory]),
        ] + $_ENV;

        try {
            require dirname(__DIR__, 2) . '/inc/object-cache-functions.php';

            $proxy = $GLOBALS['wp_object_cache'] ?? null;
            self::assertInstanceOf(ObjectCacheProxy::class, $proxy);
            wp_cache_init();
            self::assertSame($proxy, $GLOBALS['wp_object_cache'], 'The backend is connected once per request.');
            self::assertTrue(wp_cache_set('key', 'value'));
            self::assertSame('value', wp_cache_get('key', '', true));
        } finally {
            (new \Symfony\Component\Filesystem\Filesystem())->remove($directory);
        }
    }
}
