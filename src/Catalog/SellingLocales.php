<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Catalog;

use Doctrine\DBAL\Connection;
use Dyver\SyliusDyverPlugin\Scalar;

/** The locales the store's enabled channels sell in. */
final class SellingLocales
{
    public function __construct(private readonly Connection $connection)
    {
    }

    /** @return list<string> */
    public function codes(): array
    {
        return Scalar::strings($this->connection->fetchFirstColumn(
            'SELECT DISTINCT l.code FROM sylius_channel c
                JOIN sylius_channel_locales cl ON cl.channel_id = c.id
                JOIN sylius_locale l ON l.id = cl.locale_id
                WHERE c.enabled = 1
                ORDER BY l.code',
        ));
    }
}
