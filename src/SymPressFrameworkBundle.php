<?php

declare(strict_types=1);

namespace SymPress\Framework;

use SymPress\Framework\Cache\FrameworkCacheConfigurationPass;
use SymPress\Framework\Cache\GuardApplicationCachePoolsPass;
use SymPress\Framework\Cache\RemoveAbstractResetTagsPass;
use SymPress\Framework\DependencyInjection\Compiler\RegisterFallbackRouterPass;
use SymPress\Kernel\Bundle\AbstractBundle;
use Symfony\Component\Cache\DependencyInjection\CachePoolClearerPass;
use Symfony\Component\Cache\DependencyInjection\CachePoolPass;
use Symfony\Component\Cache\DependencyInjection\CachePoolPrunerPass;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Kernel\RequiredBundle;
use Symfony\Component\DependencyInjection\Kernel\ServicesBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle as SymfonyFrameworkBundle;

final class SymPressFrameworkBundle extends AbstractBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new GuardApplicationCachePoolsPass(), PassConfig::TYPE_BEFORE_REMOVING, 100);

        if (class_exists(SymfonyFrameworkBundle::class)) {
            (new SymfonyFrameworkBundle())->build($container);
            $this->buildComponentBundles($container);
            // Component bundles key process-wide caches on it; the dumper only sets it for containers split into files.
            $container->setParameter('container.build_id', '%kernel.container_class%');
            $container->addCompilerPass(
                new FrameworkCacheConfigurationPass(),
                PassConfig::TYPE_BEFORE_OPTIMIZATION,
                100,
            );
            $container->addCompilerPass(new RemoveAbstractResetTagsPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -31);
            $container->addCompilerPass(new RegisterFallbackRouterPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -1000);

            return;
        }

        $container->addCompilerPass(
            new FrameworkCacheConfigurationPass(),
            PassConfig::TYPE_BEFORE_OPTIMIZATION,
            100,
        );
        $container->addCompilerPass(new CachePoolPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION);
        $container->addCompilerPass(new RemoveAbstractResetTagsPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -31);
        $container->addCompilerPass(new RegisterFallbackRouterPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -1000);
        $container->addCompilerPass(new CachePoolPrunerPass(), PassConfig::TYPE_BEFORE_REMOVING);
        $container->addCompilerPass(new CachePoolClearerPass(), PassConfig::TYPE_BEFORE_REMOVING, -100);
    }

    /**
     * The kernel only discovers SymPress bundles, so the Symfony bundles that FrameworkBundle requires are built here:
     * ConsoleBundle on Symfony 8.1, plus the component bundles that own "framework.*" sections since 8.2.
     */
    private function buildComponentBundles(ContainerBuilder $container): void
    {
        foreach ((new \ReflectionClass(SymfonyFrameworkBundle::class))->getAttributes(RequiredBundle::class) as $attribute) {
            $class = $attribute->newInstance()->class;

            // The SymPress kernel provides the core services itself.
            if ($class === ServicesBundle::class || !class_exists($class)) {
                continue;
            }

            $bundle = new $class();
            $bundle->build($container);
            $extension = $bundle->getContainerExtension();

            if ($extension === null) {
                continue;
            }

            $container->registerExtension($extension);
        }
    }
}
