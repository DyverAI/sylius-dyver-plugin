<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\DependencyInjection;

use Dyver\SyliusDyverPlugin\Scalar;
use Sylius\Bundle\CoreBundle\DependencyInjection\PrependDoctrineMigrationsTrait;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class DyverSyliusDyverExtension extends Extension implements PrependExtensionInterface
{
    use PrependDoctrineMigrationsTrait;

    public const DEFAULT_API_URL = 'https://api.dyver.ai';

    public function load(array $configs, ContainerBuilder $container): void
    {
        $config = $this->processConfiguration(new Configuration(), $configs);
        $container->setParameter('dyver_sylius_dyver.api_url', Scalar::string($config['api_url']));

        $loader = new YamlFileLoader($container, new FileLocator(\dirname(__DIR__, 2) . '/config'));
        $loader->load('services.yaml');
    }

    public function prepend(ContainerBuilder $container): void
    {
        $container->setParameter('dyver_sylius_dyver.default_api_url', self::DEFAULT_API_URL);

        $container->prependExtensionConfig('doctrine', [
            'orm' => [
                'mappings' => [
                    'DyverSyliusDyverPlugin' => [
                        'type' => 'attribute',
                        'is_bundle' => false,
                        'dir' => \dirname(__DIR__) . '/Entity',
                        'prefix' => 'Dyver\SyliusDyverPlugin\Entity',
                    ],
                ],
            ],
        ]);

        $this->prependDoctrineMigrations($container);
    }

    public function getAlias(): string
    {
        return 'dyver_sylius_dyver';
    }

    protected function getMigrationsNamespace(): string
    {
        return 'Dyver\SyliusDyverPlugin\Migrations';
    }

    protected function getMigrationsDirectory(): string
    {
        return '@DyverSyliusDyverPlugin/src/Migrations';
    }

    /** @return list<string> */
    protected function getNamespacesOfMigrationsExecutedBefore(): array
    {
        return ['Sylius\Bundle\CoreBundle\Migrations'];
    }
}
