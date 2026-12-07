<?php

declare(strict_types=1);

namespace Tests\Dyver\SyliusDyverPlugin\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Model\TaxonInterface;

final class CatalogTest extends DyverTestCase
{
    private const CODE = 'dyver_test_t_shirt';

    protected function tearDown(): void
    {
        $em = $this->entityManager();
        $product = $em->getRepository(ProductInterface::class)->findOneBy(['code' => self::CODE]);
        if (null !== $product) {
            $em->remove($product);
            $em->flush();
        }
        parent::tearDown();
    }

    public function testCategoriesCountTheProductsLinkedToEachTaxon(): void
    {
        $body = $this->signed('GET', '/dyver/v1/categories?language=en_US');

        self::assertSame(200, $this->responseCode());
        $taxons = array_column($body['categories'], null, 'id');
        self::assertNull($taxons['category']['parent']);
        self::assertSame('t_shirts', $taxons['womens_t_shirts']['parent']);
        self::assertGreaterThan(0, $taxons['womens_t_shirts']['ownProducts']);
        self::assertSame(0, $taxons['t_shirts']['ownProducts']);
    }

    public function testSchemaListsTheAttributesTheTaxonsProductsUse(): void
    {
        $body = $this->signed('GET', '/dyver/v1/schema?language=en_US&category=womens_t_shirts');

        self::assertSame(200, $this->responseCode());
        self::assertSame('womens_t_shirts', $body['category']['id']);
        self::assertSame('Product code', $body['keys']['product']['label']);
        self::assertSame('name', $body['fields'][0]['role']);
        $attributes = array_column($body['attributes'], null, 'id');
        self::assertGreaterThan(0, $attributes['t_shirt_brand']['usedBy']);
        self::assertSame(0, $attributes['jeans_brand']['usedBy']);
        self::assertContains('t_shirt_size', array_column($body['options'], 'id'));
    }

    public function testSchemaAnswersNotFoundForAnUnknownTaxon(): void
    {
        $this->signed('GET', '/dyver/v1/schema?language=en_US&category=nope');

        self::assertSame(404, $this->responseCode());
    }

    public function testUpsertCreatesADisabledProductInItsCategoryThenUpdatesIt(): void
    {
        $created = $this->signed('POST', '/dyver/v1/upsert', ['language' => 'en_US', 'items' => [$this->item('Linen Tee')]]);

        self::assertSame(200, $this->responseCode());
        self::assertSame([['key' => self::CODE, 'accepted' => true, 'created' => true, 'reasons' => []]], $created['results']);

        $product = $this->product();
        self::assertFalse($product->isEnabled());
        self::assertCount(0, $product->getChannels());
        self::assertSame('womens_t_shirts', $product->getMainTaxon()?->getCode());
        self::assertEqualsCanonicalizing(
            ['t_shirts', 'womens_t_shirts'],
            array_map(static fn (TaxonInterface $t): ?string => $t->getCode(), $product->getTaxons()->toArray()),
        );
        self::assertSame('Linen Tee', $product->getTranslation('en_US')->getName());
        self::assertSame('linen-tee', $product->getTranslation('en_US')->getSlug());
        self::assertSame('Leinen-Shirt', $product->getTranslation('de_DE')->getName());
        self::assertSame('Dyver Wear', $product->getAttributeByCodeAndLocale('t_shirt_brand', 'en_US')?->getValue());
        self::assertSame([self::CODE], $product->getVariants()->map(static fn ($v) => $v->getCode())->getValues());

        $updated = $this->signed('POST', '/dyver/v1/upsert', ['language' => 'en_US', 'items' => [$this->item('Linen Tee Classic')]]);

        self::assertSame(['key' => self::CODE, 'accepted' => true, 'created' => false, 'reasons' => []], $updated['results'][0]);
        self::assertSame('Linen Tee Classic', $this->product()->getTranslation('en_US')->getName());
        self::assertCount(1, $this->product()->getVariants());
    }

    public function testUpsertRefusesAnItemNamingSomethingTheStoreLacksAndSavesNothing(): void
    {
        $item = ['category' => 'no_such_taxon', 'attributes' => [['id' => 'no_such_attribute', 'value' => 'x']]] + $this->item('Linen Tee');

        $body = $this->signed('POST', '/dyver/v1/upsert', ['language' => 'en_US', 'items' => [$item]]);

        self::assertFalse($body['results'][0]['accepted']);
        self::assertContains('Taxon "no_such_taxon" is not in the store', $body['results'][0]['reasons']);
        self::assertContains('Attribute "no_such_attribute" is not in the store', $body['results'][0]['reasons']);
        self::assertNull($this->entityManager()->getRepository(ProductInterface::class)->findOneBy(['code' => self::CODE]));
    }

    /** @return array<string, mixed> */
    private function item(string $name): array
    {
        return [
            'key' => self::CODE,
            'category' => 'womens_t_shirts',
            'categories' => ['t_shirts', 'womens_t_shirts'],
            'texts' => [
                'en_US' => ['name' => $name, 'description' => 'A light linen T-shirt.'],
                'de_DE' => ['name' => 'Leinen-Shirt'],
            ],
            'attributes' => [['id' => 't_shirt_brand', 'value' => 'Dyver Wear']],
            'images' => [],
            'values' => [],
            'variants' => [],
        ];
    }

    private function product(): ProductInterface
    {
        $em = $this->entityManager();
        $em->clear();
        $product = $em->getRepository(ProductInterface::class)->findOneBy(['code' => self::CODE]);
        self::assertInstanceOf(ProductInterface::class, $product);

        return $product;
    }

    private function entityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $em */
        $em = static::getContainer()->get('doctrine.orm.entity_manager');

        return $em;
    }
}
