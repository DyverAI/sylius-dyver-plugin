<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Catalog\Upsert;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\Persistence\ManagerRegistry;
use Dyver\SyliusDyverPlugin\Catalog\SellingLocales;
use Dyver\SyliusDyverPlugin\Scalar;
use Sylius\Component\Attribute\Model\AttributeValueInterface;
use Sylius\Component\Core\Model\ProductImageInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\ProductTaxonInterface;
use Sylius\Component\Core\Model\ProductVariantInterface;
use Sylius\Component\Core\Model\TaxonInterface;
use Sylius\Component\Product\Factory\ProductFactoryInterface;
use Sylius\Component\Product\Factory\ProductVariantFactoryInterface;
use Sylius\Component\Product\Generator\SlugGeneratorInterface;
use Sylius\Component\Product\Model\ProductAttributeInterface;
use Sylius\Component\Product\Model\ProductAttributeValueInterface;
use Sylius\Component\Product\Model\ProductOptionInterface;
use Sylius\Component\Product\Model\ProductOptionValueInterface;
use Sylius\Resource\Doctrine\Persistence\RepositoryInterface;
use Sylius\Resource\Factory\FactoryInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/** A new product starts disabled and in no channel: price, stock and channels stay with the merchant. */
final class ProductUpserter
{
    private const TRANSLATION_SETTERS = [
        'name' => 'setName',
        'slug' => 'setSlug',
        'description' => 'setDescription',
        'shortDescription' => 'setShortDescription',
        'metaKeywords' => 'setMetaKeywords',
        'metaDescription' => 'setMetaDescription',
    ];

    /**
     * @param RepositoryInterface<ProductInterface> $productRepository
     * @param RepositoryInterface<ProductVariantInterface> $variantRepository
     * @param RepositoryInterface<ProductAttributeInterface> $attributeRepository
     * @param RepositoryInterface<ProductOptionInterface> $optionRepository
     * @param RepositoryInterface<ProductOptionValueInterface> $optionValueRepository
     * @param RepositoryInterface<TaxonInterface> $taxonRepository
     * @param ProductFactoryInterface<ProductInterface> $productFactory
     * @param ProductVariantFactoryInterface<ProductVariantInterface> $variantFactory
     * @param FactoryInterface<ProductAttributeValueInterface> $attributeValueFactory
     * @param FactoryInterface<ProductTaxonInterface> $productTaxonFactory
     */
    public function __construct(
        private readonly ManagerRegistry $doctrine,
        private readonly RepositoryInterface $productRepository,
        private readonly RepositoryInterface $variantRepository,
        private readonly RepositoryInterface $attributeRepository,
        private readonly RepositoryInterface $optionRepository,
        private readonly RepositoryInterface $optionValueRepository,
        private readonly RepositoryInterface $taxonRepository,
        private readonly ProductFactoryInterface $productFactory,
        private readonly ProductVariantFactoryInterface $variantFactory,
        private readonly FactoryInterface $attributeValueFactory,
        private readonly FactoryInterface $productTaxonFactory,
        private readonly SlugGeneratorInterface $slugGenerator,
        private readonly ValidatorInterface $validator,
        private readonly ImageImporter $images,
        private readonly SellingLocales $sellingLocales,
    ) {
    }

    /** @param array<mixed> $item */
    public function upsert(string $locale, array $item, Deadline $deadline): UpsertResult
    {
        $code = Scalar::string($item['key'] ?? '');
        if ('' === $code) {
            return new UpsertResult($code, false, false, ['The item has no product code']);
        }

        [$images, $imageProblems] = $this->images->download(Scalar::strings($item['images'] ?? null), $deadline);

        try {
            return $this->write($code, $locale, $item, $images, $imageProblems);
        } finally {
            $this->images->discard($images);
        }
    }

    /**
     * @param array<mixed> $item
     * @param list<ProductImageInterface> $images
     * @param list<string> $imageProblems
     */
    private function write(string $code, string $locale, array $item, array $images, array $imageProblems): UpsertResult
    {
        $em = $this->entityManager();
        $em->beginTransaction();

        try {
            /** @var ProductInterface|null $product */
            $product = $this->productRepository->findOneBy(['code' => $code]);
            $created = null === $product;
            if (null === $product) {
                $product = $this->productFactory->createNew();
                $product->setCode($code);
                $product->setEnabled(false);
            }
            $product->setCurrentLocale($locale);
            $product->setFallbackLocale($locale);

            $reasons = [];
            foreach (self::translations($item['texts'] ?? null) as $translationLocale => $values) {
                $this->applyTranslation($product, $translationLocale, $values);
            }
            $product->setFallbackLocale($locale);
            $reasons = [...$reasons, ...$this->applyTaxons($product, Scalar::string($item['category'] ?? null), Scalar::strings($item['categories'] ?? null))];
            $reasons = [...$reasons, ...$this->applyAttributes($product, $locale, self::entries($item['attributes'] ?? null))];
            $reasons = [...$reasons, ...$this->applyVariants($product, self::entries($item['variants'] ?? null))];
            if ([] !== $reasons) {
                throw new ItemRejected($reasons);
            }

            $violations = $this->validator->validate($product, null, ['sylius']);
            if (\count($violations) > 0) {
                $messages = [];
                foreach ($violations as $violation) {
                    $messages[] = RefusalReason::from($violation);
                }

                throw new ItemRejected($messages);
            }

            $em->persist($product);
            $em->flush();
            $this->images->replace($product, $images);
            $em->flush();
            $em->commit();

            return new UpsertResult($code, true, $created, $imageProblems);
        } catch (ItemRejected $rejected) {
            $this->rollBack($em);

            return new UpsertResult($code, false, false, $rejected->reasons);
        } catch (\Throwable $error) {
            $this->rollBack($em);

            return new UpsertResult($code, false, false, ['The store could not save the product: ' . $error->getMessage()]);
        }
    }

    /** @param array<mixed> $values */
    private function applyTranslation(ProductInterface $product, string $locale, array $values): void
    {
        // getTranslation() hands back the fallback locale's translation when this locale has none yet.
        $product->setFallbackLocale($locale);
        $translation = $product->getTranslation($locale);
        foreach (self::TRANSLATION_SETTERS as $field => $setter) {
            if (isset($values[$field]) && '' !== $values[$field]) {
                $translation->{$setter}(Scalar::string($values[$field]));
            }
        }
        if (null === $translation->getSlug() && null !== $translation->getName()) {
            $translation->setSlug($this->slugGenerator->generate($translation->getName()));
        }
    }

    /**
     * @param list<string> $taxonCodes
     *
     * @return list<string>
     */
    private function applyTaxons(ProductInterface $product, string $mainCode, array $taxonCodes): array
    {
        /** @var TaxonInterface|null $main */
        $main = $this->taxonRepository->findOneBy(['code' => $mainCode]);
        if (null === $main) {
            return [sprintf('Taxon "%s" is not in the store', $mainCode)];
        }
        $product->setMainTaxon($main);

        $reasons = [];
        foreach (array_unique([...$taxonCodes, $mainCode]) as $taxonCode) {
            /** @var TaxonInterface|null $taxon */
            $taxon = $this->taxonRepository->findOneBy(['code' => $taxonCode]);
            if (null === $taxon) {
                $reasons[] = sprintf('Taxon "%s" is not in the store', $taxonCode);

                continue;
            }
            if ($product->hasTaxon($taxon)) {
                continue;
            }
            $link = $this->productTaxonFactory->createNew();
            $link->setProduct($product);
            $link->setTaxon($taxon);
            $product->addProductTaxon($link);
        }

        return $reasons;
    }

    /**
     * @param list<array<array-key, mixed>> $values
     *
     * @return list<string>
     */
    private function applyAttributes(ProductInterface $product, string $locale, array $values): array
    {
        $reasons = [];
        foreach ($values as $entry) {
            $code = Scalar::string($entry['id'] ?? null);
            /** @var ProductAttributeInterface|null $attribute */
            $attribute = $this->attributeRepository->findOneBy(['code' => $code]);
            if (null === $attribute) {
                $reasons[] = sprintf('Attribute "%s" is not in the store', $code);

                continue;
            }

            try {
                $typed = $this->typed($attribute, $entry['value'] ?? null);
            } catch (\InvalidArgumentException $error) {
                $reasons[] = sprintf('%s: %s', $attribute->getName() ?? $code, $error->getMessage());

                continue;
            }
            foreach ($this->localesOf($attribute, Scalar::string($entry['language'] ?? null), $locale) as $localeCode) {
                $value = $this->attributeValue($product, $code, $localeCode);
                if (null === $value) {
                    $value = $this->attributeValueFactory->createNew();
                    $value->setAttribute($attribute);
                    $value->setLocaleCode($localeCode);
                    $product->addAttribute($value);
                }
                $value->setValue($typed);
            }
        }

        return $reasons;
    }

    /**
     * A translatable value that is not words (a select's keys, a number) is the same in every locale.
     *
     * @return list<string|null>
     */
    private function localesOf(ProductAttributeInterface $attribute, string $language, string $batchLocale): array
    {
        if (!$attribute->isTranslatable()) {
            return [null];
        }
        if ('' !== $language) {
            return [$language];
        }
        if (\in_array($attribute->getType(), ['text', 'textarea'], true)) {
            return [$batchLocale];
        }

        return array_values(array_unique([$batchLocale, ...$this->sellingLocales->codes()]));
    }

    private function attributeValue(ProductInterface $product, string $code, ?string $localeCode): ?AttributeValueInterface
    {
        foreach ($product->getAttributes() as $value) {
            if ($value->getAttribute()?->getCode() === $code && $value->getLocaleCode() === $localeCode) {
                return $value;
            }
        }

        return null;
    }

    private function typed(ProductAttributeInterface $attribute, mixed $raw): mixed
    {
        return match ($attribute->getStorageType()) {
            AttributeValueInterface::STORAGE_JSON => Scalar::strings((array) $raw),
            AttributeValueInterface::STORAGE_BOOLEAN => (bool) $raw,
            AttributeValueInterface::STORAGE_INTEGER => is_numeric($raw) ? (int) $raw : throw new \InvalidArgumentException('not a whole number'),
            AttributeValueInterface::STORAGE_FLOAT => is_numeric($raw)
                ? ('percent' === $attribute->getType() ? (float) $raw / 100 : (float) $raw)
                : throw new \InvalidArgumentException('not a number'),
            AttributeValueInterface::STORAGE_DATE, AttributeValueInterface::STORAGE_DATETIME => new \DateTime(Scalar::string($raw)),
            default => Scalar::string($raw),
        };
    }

    /**
     * A product sent without variants is sold as one item, so it gets a single variant under its own code.
     *
     * @param list<array<array-key, mixed>> $variants
     *
     * @return list<string>
     */
    private function applyVariants(ProductInterface $product, array $variants): array
    {
        $reasons = [];
        if ([] === $variants && $product->getVariants()->isEmpty()) {
            $variants = [['key' => $product->getCode(), 'options' => []]];
        }
        foreach ($variants as $entry) {
            $variantCode = Scalar::string($entry['key'] ?? null);
            /** @var ProductVariantInterface|null $variant */
            $variant = $this->variantRepository->findOneBy(['code' => $variantCode]);
            if (null !== $variant && $variant->getProduct() !== $product) {
                $reasons[] = sprintf('Variant code "%s" belongs to another product', $variantCode);

                continue;
            }
            if (null === $variant) {
                $variant = $this->variantFactory->createForProduct($product);
                $variant->setCode($variantCode);
                $product->addVariant($variant);
            }
            $options = $entry['options'] ?? null;
            foreach (\is_array($options) ? $options : [] as $optionCode => $valueCode) {
                /** @var ProductOptionInterface|null $option */
                $option = $this->optionRepository->findOneBy(['code' => (string) $optionCode]);
                /** @var ProductOptionValueInterface|null $optionValue */
                $optionValue = null === $option ? null : $this->optionValueRepository->findOneBy(['code' => Scalar::string($valueCode), 'option' => $option]);
                if (null === $option) {
                    $reasons[] = sprintf('Option "%s" is not in the store', $optionCode);
                } elseif (null === $optionValue) {
                    $reasons[] = sprintf('Option value "%s" is not in the store', Scalar::string($valueCode));
                } else {
                    if (!$product->hasOption($option)) {
                        $product->addOption($option);
                    }
                    if (!$variant->hasOptionValue($optionValue)) {
                        $variant->addOptionValue($optionValue);
                    }
                }
            }
        }

        return $reasons;
    }

    /** @return array<string, array<array-key, mixed>> */
    private static function translations(mixed $value): array
    {
        $out = [];
        foreach (\is_array($value) ? $value : [] as $locale => $values) {
            if (\is_string($locale) && '' !== $locale && \is_array($values)) {
                $out[$locale] = $values;
            }
        }

        return $out;
    }

    /** @return list<array<array-key, mixed>> */
    private static function entries(mixed $value): array
    {
        return \is_array($value) ? array_values(array_filter($value, \is_array(...))) : [];
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = $this->doctrine->getManager();
        if (!$em->isOpen()) {
            $this->doctrine->resetManager();
            /** @var EntityManagerInterface $em */
            $em = $this->doctrine->getManager();
        }

        return $em;
    }

    private function rollBack(EntityManagerInterface $em): void
    {
        if ($em->getConnection()->isTransactionActive()) {
            $em->rollback();
        }
        $em->clear();
    }
}
