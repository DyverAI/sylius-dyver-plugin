<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\DependencyInjection;

use Symfony\Component\Config\Definition\Builder\TreeBuilder;
use Symfony\Component\Config\Definition\ConfigurationInterface;

final class Configuration implements ConfigurationInterface
{
    public function getConfigTreeBuilder(): TreeBuilder
    {
        $treeBuilder = new TreeBuilder('dyver_sylius_dyver');

        $treeBuilder->getRootNode()
            ->children()
                ->scalarNode('api_url')
                    ->info('Where Dyver answers; override with DYVER_API_URL for a test environment.')
                    ->defaultValue('%env(default:dyver_sylius_dyver.default_api_url:DYVER_API_URL)%')
                ->end()
            ->end();

        return $treeBuilder;
    }
}
