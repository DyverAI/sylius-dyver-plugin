<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Catalog;

use Dyver\SyliusDyverPlugin\DyverSyliusDyverPlugin;
use Sylius\Bundle\CoreBundle\SyliusCoreBundle;
use Sylius\Component\Core\Model\ChannelInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;

final class StoreReader
{
    /** @param RepositoryInterface<ChannelInterface> $channelRepository */
    public function __construct(
        private readonly RepositoryInterface $channelRepository,
        private readonly SellingLocales $sellingLocales,
    ) {
    }

    /** @return array<string, mixed> */
    public function read(): array
    {
        $languages = $this->sellingLocales->codes();

        return [
            'platform' => 'sylius',
            'platformVersion' => SyliusCoreBundle::VERSION,
            'pluginVersion' => DyverSyliusDyverPlugin::VERSION,
            'defaultLanguage' => $this->defaultLanguage() ?? ($languages[0] ?? null),
            'languages' => $languages,
        ];
    }

    /** Sylius keeps one product with a translation per locale, so the store has one main language: the default locale most enabled channels share. */
    private function defaultLanguage(): ?string
    {
        $votes = [];
        foreach ($this->channelRepository->findAll() as $channel) {
            $code = $channel->isEnabled() ? $channel->getDefaultLocale()?->getCode() : null;
            if (null !== $code) {
                $votes[$code] = ($votes[$code] ?? 0) + 1;
            }
        }
        ksort($votes);
        arsort($votes);

        return array_key_first($votes);
    }
}
