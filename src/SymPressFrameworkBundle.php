<?php

declare(strict_types=1);

namespace SymPress\Framework;

use SymPress\Framework\Cache\FrameworkCacheConfigurationPass;
use SymPress\Framework\Cache\GuardApplicationCachePoolsPass;
use SymPress\Framework\Cache\RemoveAbstractResetTagsPass;
use SymPress\Framework\DependencyInjection\Compiler\RegisterFallbackRouterPass;
use SymPress\Kernel\Bundle\AbstractBundle;
use Symfony\Component\Cache\CacheBundle;
use Symfony\Component\Cache\DependencyInjection\CachePoolClearerPass;
use Symfony\Component\Cache\DependencyInjection\CachePoolPass;
use Symfony\Component\Cache\DependencyInjection\CachePoolPrunerPass;
use Symfony\Component\Console\ConsoleBundle;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle as SymfonyFrameworkBundle;

final class SymPressFrameworkBundle extends AbstractBundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);
        $container->addCompilerPass(new GuardApplicationCachePoolsPass(), PassConfig::TYPE_BEFORE_REMOVING, 100);

        if (class_exists(SymfonyFrameworkBundle::class)) {
            (new SymfonyFrameworkBundle())->build($container);
            // Symfony 8.2 moved the cache pool compiler passes into CacheBundle.
            if (
                class_exists(CacheBundle::class)
                && !array_any(
                    $container->getCompilerPassConfig()->getBeforeOptimizationPasses(),
                    static fn (CompilerPassInterface $pass): bool => $pass instanceof CachePoolPass,
                )
            ) {
                (new CacheBundle())->build($container);
            }
            // FrameworkBundle requires ConsoleBundle (#[RequiredBundle]); its debug services decorate console services.
            $console = new ConsoleBundle();
            $console->build($container);
            $container->registerExtension($console->getContainerExtension());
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
}
