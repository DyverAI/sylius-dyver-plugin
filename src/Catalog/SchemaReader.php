<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Catalog;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Dyver\SyliusDyverPlugin\Scalar;
use Sylius\Component\Attribute\AttributeType\SelectAttributeType;
use Sylius\Component\Product\Model\ProductAttributeInterface;
use Sylius\Component\Product\Model\ProductOptionInterface;
use Sylius\Component\Product\Model\ProductOptionValueInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;

final class SchemaReader
{
    private const KEYS = [
        'product' => ['label' => 'Product code', 'maxLength' => 255],
        'variant' => ['label' => 'Variant code', 'maxLength' => 255],
    ];

    /** The slug is not required: the store makes one from the name. */
    private const FIELDS = [
        ['code' => 'name', 'label' => 'Name', 'role' => 'name', 'required' => true, 'translatable' => true, 'minLength' => 2, 'maxLength' => 255],
        ['code' => 'slug', 'label' => 'Slug', 'role' => 'slug', 'required' => false, 'translatable' => true, 'maxLength' => 255],
        ['code' => 'description', 'label' => 'Description', 'role' => 'description', 'required' => false, 'translatable' => true],
        ['code' => 'shortDescription', 'label' => 'Short description', 'role' => 'short_description', 'required' => false, 'translatable' => true],
        ['code' => 'metaKeywords', 'label' => 'Meta keywords', 'role' => 'meta_keywords', 'required' => false, 'translatable' => true, 'maxLength' => 255],
        ['code' => 'metaDescription', 'label' => 'Meta description', 'role' => 'meta_description', 'required' => false, 'translatable' => true, 'maxLength' => 255],
    ];

    /**
     * @param RepositoryInterface<ProductAttributeInterface> $attributeRepository
     * @param RepositoryInterface<ProductOptionInterface> $optionRepository
     */
    public function __construct(
        private readonly Connection $connection,
        private readonly RepositoryInterface $attributeRepository,
        private readonly RepositoryInterface $optionRepository,
        private readonly string $defaultLocale,
        private readonly SellingLocales $sellingLocales,
    ) {
    }

    /**
     * `usedBy` counts the products under the taxon.
     *
     * @return array<string, mixed>|null null when the taxon does not exist
     */
    public function read(string $locale, string $taxonCode): ?array
    {
        $node = $this->taxonNode($taxonCode);
        if (null === $node) {
            return null;
        }
        $productIds = $this->productIdsUnder($node);
        $attributeUsage = $this->usage('sylius_product_attribute_value', 'attribute_id', $productIds);
        $optionUsage = $this->usage('sylius_product_options', 'option_id', $productIds);

        return [
            'language' => $locale,
            'languages' => $this->sellingLocales->codes(),
            'category' => ['id' => $taxonCode, 'products' => \count($productIds)],
            'keys' => self::KEYS,
            'fields' => self::FIELDS,
            'attributes' => array_map(
                fn (ProductAttributeInterface $attribute): array => $this->attribute($attribute, $locale, $attributeUsage),
                $this->attributeRepository->findBy([], ['position' => 'ASC']),
            ),
            'options' => array_map(
                fn (ProductOptionInterface $option): array => $this->option($option, $locale, $optionUsage),
                $this->optionRepository->findBy([], ['position' => 'ASC']),
            ),
        ];
    }

    /** @return array{code: string, tree_root: int, tree_left: int, tree_right: int}|null */
    private function taxonNode(string $taxonCode): ?array
    {
        $node = $this->connection->fetchAssociative(
            'SELECT code, tree_root, tree_left, tree_right FROM sylius_taxon WHERE code = :code',
            ['code' => $taxonCode],
        );

        return false === $node ? null : self::node($node);
    }

    /**
     * @param array<string, mixed> $row
     *
     * @return array{code: string, tree_root: int, tree_left: int, tree_right: int}
     */
    private static function node(array $row): array
    {
        return [
            'code' => Scalar::string($row['code']),
            'tree_root' => Scalar::int($row['tree_root']),
            'tree_left' => Scalar::int($row['tree_left']),
            'tree_right' => Scalar::int($row['tree_right']),
        ];
    }

    /**
     * @param array{tree_root: int, tree_left: int, tree_right: int} $taxon
     *
     * @return list<int>
     */
    private function productIdsUnder(array $taxon): array
    {
        $ids = $this->connection->fetchFirstColumn(
            <<<'SQL'
                SELECT pt.product_id FROM sylius_product_taxon pt
                JOIN sylius_taxon t ON t.id = pt.taxon_id
                WHERE t.tree_root = :root AND t.tree_left BETWEEN :left AND :right
                UNION
                SELECT p.id FROM sylius_product p
                JOIN sylius_taxon t ON t.id = p.main_taxon_id
                WHERE t.tree_root = :root AND t.tree_left BETWEEN :left AND :right
                SQL,
            ['root' => $taxon['tree_root'], 'left' => $taxon['tree_left'], 'right' => $taxon['tree_right']],
        );

        return Scalar::ints($ids);
    }

    /**
     * @param list<int> $productIds
     *
     * @return array<int, int> definition id => number of products
     */
    private function usage(string $table, string $column, array $productIds): array
    {
        if ([] === $productIds) {
            return [];
        }

        $rows = $this->connection->fetchAllKeyValue(
            "SELECT {$column}, COUNT(DISTINCT product_id) FROM {$table} WHERE product_id IN (:ids) GROUP BY {$column}",
            ['ids' => $productIds],
            ['ids' => ArrayParameterType::INTEGER],
        );

        $usage = [];
        foreach ($rows as $id => $count) {
            $usage[Scalar::int($id)] = Scalar::int($count);
        }

        return $usage;
    }

    /**
     * @param array<int, int> $usage
     *
     * @return array<string, mixed>
     */
    private function attribute(ProductAttributeInterface $attribute, string $locale, array $usage): array
    {
        $select = SelectAttributeType::TYPE === $attribute->getType();
        $configuration = $attribute->getConfiguration();
        $values = [];
        $choices = $select ? ($configuration['choices'] ?? []) : [];
        foreach (\is_array($choices) ? $choices : [] as $key => $labels) {
            $values[] = ['id' => (string) $key, 'label' => $this->choiceLabel((array) $labels, $locale)];
        }

        return [
            'id' => $attribute->getCode(),
            'name' => $attribute->getTranslation($locale)->getName() ?? $attribute->getCode(),
            'type' => $attribute->getType(),
            'translatable' => $attribute->isTranslatable(),
            'multiple' => $select && (bool) ($configuration['multiple'] ?? false),
            'allowsCustom' => !$select,
            'usedBy' => $usage[Scalar::int($attribute->getId())] ?? 0,
            'values' => $values,
        ];
    }

    /** @param array<mixed> $labels */
    private function choiceLabel(array $labels, string $locale): string
    {
        return Scalar::string($labels[$locale] ?? $labels[$this->defaultLocale] ?? (reset($labels) ?: ''));
    }

    /**
     * @param array<int, int> $usage
     *
     * @return array<string, mixed>
     */
    private function option(ProductOptionInterface $option, string $locale, array $usage): array
    {
        return [
            'id' => $option->getCode(),
            'name' => $option->getTranslation($locale)->getName() ?? $option->getCode(),
            'usedBy' => $usage[Scalar::int($option->getId())] ?? 0,
            'values' => array_values(array_map(
                static fn (ProductOptionValueInterface $value): array => [
                    'id' => $value->getCode(),
                    'label' => $value->getTranslation($locale)->getValue() ?? $value->getCode(),
                ],
                $option->getValues()->toArray(),
            )),
        ];
    }
}
