<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Catalog;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Dyver\SyliusDyverPlugin\Scalar;

/** The store's own view of products Dyver reports pushing: Dyver knows the code, only the store knows whether it is live. */
final class DyverProducts
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $defaultLocale,
    ) {
    }

    /**
     * @param list<string> $codes
     *
     * @return array<string, array{productId: int, name: ?string, enabled: bool}>
     */
    public function byCode(array $codes): array
    {
        if ([] === $codes) {
            return [];
        }
        $rows = $this->connection->fetchAllAssociative(
            'SELECT p.code, p.id, p.enabled, COALESCE(t.name, f.name) AS name
             FROM sylius_product p
             LEFT JOIN sylius_product_translation t ON t.translatable_id = p.id AND t.locale = :locale
             LEFT JOIN sylius_product_translation f ON f.id = (
                 SELECT MIN(f2.id) FROM sylius_product_translation f2 WHERE f2.translatable_id = p.id
             )
             WHERE p.code IN (:codes)',
            ['locale' => $this->defaultLocale, 'codes' => $codes],
            ['codes' => ArrayParameterType::STRING],
        );
        $products = [];
        foreach ($rows as $row) {
            $products[Scalar::string($row['code'])] = [
                'productId' => Scalar::int($row['id']),
                'name' => Scalar::nullableString($row['name']),
                'enabled' => (bool) $row['enabled'],
            ];
        }

        return $products;
    }
}
