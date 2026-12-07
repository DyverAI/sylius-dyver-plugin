<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Catalog;

use Doctrine\DBAL\Connection;
use Dyver\SyliusDyverPlugin\Scalar;

final class TaxonReader
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $defaultLocale,
    ) {
    }

    /**
     * `ownProducts` counts products linked to none of the taxon's descendants, so a parent holding its own shows.
     *
     * @return list<array{id: string, name: string, parent: ?string, position: int, enabled: bool, products: int, ownProducts: int}>
     */
    public function read(string $locale): array
    {
        $rows = $this->connection->fetchAllAssociative(
            <<<'SQL'
                SELECT t.code, p.code AS parent, t.position, t.enabled,
                       COALESCE(tr.name, fallback.name, t.code) AS name,
                       (SELECT COUNT(DISTINCT pt.product_id) FROM sylius_product_taxon pt WHERE pt.taxon_id = t.id) AS products,
                       (SELECT COUNT(DISTINCT pt.product_id) FROM sylius_product_taxon pt
                        WHERE pt.taxon_id = t.id AND NOT EXISTS (
                            SELECT 1 FROM sylius_product_taxon below
                            JOIN sylius_taxon d ON d.id = below.taxon_id
                            WHERE below.product_id = pt.product_id AND d.tree_root = t.tree_root
                              AND d.tree_left > t.tree_left AND d.tree_right < t.tree_right
                        )) AS own_products
                FROM sylius_taxon t
                LEFT JOIN sylius_taxon p ON p.id = t.parent_id
                LEFT JOIN sylius_taxon_translation tr ON tr.translatable_id = t.id AND tr.locale = :locale
                LEFT JOIN sylius_taxon_translation fallback ON fallback.translatable_id = t.id AND fallback.locale = :fallback
                ORDER BY t.tree_root, t.tree_left
                SQL,
            ['locale' => $locale, 'fallback' => $this->defaultLocale],
        );

        return array_map(static fn (array $row): array => [
            'id' => Scalar::string($row['code']),
            'name' => Scalar::string($row['name']),
            'parent' => Scalar::nullableString($row['parent']),
            'position' => Scalar::int($row['position']),
            'enabled' => (bool) $row['enabled'],
            'products' => Scalar::int($row['products']),
            'ownProducts' => Scalar::int($row['own_products']),
        ], $rows);
    }
}
