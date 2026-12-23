<?php

declare(strict_types=1);

namespace SymPress\Framework\ObjectCache;

final class ObjectCacheDropIn
{
    /**
     * Without a persistent backend WordPress must keep its own cache: only then does it store
     * transients and the cron lock in the database instead of losing them after the request.
     */
    public static function boot(): bool
    {
        $config = (new CacheConfigFactory())->create();
        $backend = (new CacheAdapterFactory())->createPersistent($config);

        if ($backend instanceof ObjectCacheAdapter && $backend->isRequestLocal()) {
            return false;
        }

        self::start($config, $backend);

        return true;
    }

    public static function init(): ObjectCacheProxy
    {
        $config = (new CacheConfigFactory())->create();

        return self::start($config, (new CacheAdapterFactory())->createPersistent($config));
    }

    private static function start(CacheConfig $config, ObjectCacheBackendInterface $backend): ObjectCacheProxy
    {
        $proxy = new ObjectCacheProxy(
            (new CacheAdapterFactory())->createRuntime(),
            $backend,
            self::keyGenerator(),
            $config->inMemory,
        );

        $GLOBALS['wp_object_cache'] = $proxy;

        return $proxy;
    }

    public static function proxy(): ObjectCacheProxy
    {
        $cache = $GLOBALS['wp_object_cache'] ?? null;

        if ($cache instanceof ObjectCacheProxy) {
            return $cache;
        }

        return self::init();
    }

    private static function keyGenerator(): CacheKeyGenerator
    {
        if (function_exists('is_multisite') && is_multisite() && function_exists('get_current_blog_id')) {
            return new CacheKeyGenerator((int) get_current_blog_id());
        }

        return new CacheKeyGenerator();
    }
}
