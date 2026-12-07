<?php

declare(strict_types=1);

namespace Tests\Dyver\SyliusDyverPlugin\Functional;

use Dyver\SyliusDyverPlugin\Connection\ConnectionStore;
use Dyver\SyliusDyverPlugin\Security\RequestSignature;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

abstract class DyverTestCase extends WebTestCase
{
    protected const SECRET = 'test-secret-shared-with-dyver';

    protected KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->connections()->replace('00000000-0000-4000-8000-000000000001', 'http://localhost', self::SECRET, 'Test customer');
    }

    protected function tearDown(): void
    {
        $this->connections()->clear();
        parent::tearDown();
    }

    protected function connections(): ConnectionStore
    {
        /** @var ConnectionStore $store */
        $store = static::getContainer()->get(ConnectionStore::class);

        return $store;
    }

    /**
     * @param array<string, mixed>|null $json
     * @param array<string, string>|null $headers overrides the signed headers, for requests that must fail
     *
     * @return array<string, mixed>
     */
    protected function signed(string $method, string $uri, ?array $json = null, ?array $headers = null): array
    {
        $body = null === $json ? '' : json_encode($json, \JSON_THROW_ON_ERROR);
        $headers ??= RequestSignature::headers(self::SECRET, RequestSignature::DYVER_TO_STORE, $method, $uri, $body);
        $server = ['CONTENT_TYPE' => 'application/json'];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $this->client->request($method, $uri, [], [], $server, $body);

        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) $this->client->getResponse()->getContent(), true, 512, \JSON_THROW_ON_ERROR);

        return $decoded;
    }

    protected function responseCode(): int
    {
        return $this->client->getResponse()->getStatusCode();
    }
}
