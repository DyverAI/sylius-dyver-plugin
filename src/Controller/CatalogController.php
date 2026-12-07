<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Controller;

use Dyver\SyliusDyverPlugin\Catalog\SchemaReader;
use Dyver\SyliusDyverPlugin\Catalog\StoreReader;
use Dyver\SyliusDyverPlugin\Catalog\TaxonReader;
use Dyver\SyliusDyverPlugin\Catalog\Upsert\Deadline;
use Dyver\SyliusDyverPlugin\Catalog\Upsert\ProductUpserter;
use Dyver\SyliusDyverPlugin\Scalar;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class CatalogController
{
    private const MAX_ITEMS = 100;

    /** Well inside the five minutes Dyver waits for a write, which it never retries. */
    private const IMAGE_SECONDS = 120;

    public function __construct(
        private readonly StoreReader $store,
        private readonly TaxonReader $taxons,
        private readonly SchemaReader $schema,
        private readonly ProductUpserter $upserter,
        private readonly string $defaultLocale,
    ) {
    }

    public function store(): JsonResponse
    {
        return new JsonResponse($this->store->read());
    }

    public function categories(Request $request): JsonResponse
    {
        $language = $this->language($request);

        return new JsonResponse(['language' => $language, 'categories' => $this->taxons->read($language)]);
    }

    public function schema(Request $request): JsonResponse
    {
        $category = (string) $request->query->get('category');
        $schema = '' === $category ? null : $this->schema->read($this->language($request), $category);
        if (null === $schema) {
            return new JsonResponse(['error' => 'category_not_found', 'category' => $category], Response::HTTP_NOT_FOUND);
        }

        return new JsonResponse($schema);
    }

    /** One result per item, in the order sent; a refused item never stops the others. */
    public function upsert(Request $request): JsonResponse
    {
        try {
            $payload = json_decode($request->getContent(), true, 64, \JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return new JsonResponse(['error' => 'invalid_json'], Response::HTTP_BAD_REQUEST);
        }
        $language = \is_array($payload) ? Scalar::string($payload['language'] ?? '') : '';
        $items = \is_array($payload) ? ($payload['items'] ?? null) : null;
        if ('' === $language || !\is_array($items) || \count($items) > self::MAX_ITEMS) {
            return new JsonResponse(['error' => 'invalid_request'], Response::HTTP_BAD_REQUEST);
        }

        $deadline = Deadline::in(self::IMAGE_SECONDS);
        $results = [];
        foreach ($items as $item) {
            $results[] = $this->upserter->upsert($language, \is_array($item) ? $item : [], $deadline)->toArray();
        }

        return new JsonResponse(['results' => $results]);
    }

    private function language(Request $request): string
    {
        return (string) $request->query->get('language', $this->defaultLocale);
    }
}
