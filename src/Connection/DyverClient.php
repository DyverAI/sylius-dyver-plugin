<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Connection;

use Dyver\SyliusDyverPlugin\DyverSyliusDyverPlugin;
use Dyver\SyliusDyverPlugin\Scalar;
use Dyver\SyliusDyverPlugin\Security\RequestSignature;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final class DyverClient
{
    private const TIMEOUT = 60;

    /** The admin page waits on it. */
    private const SUMMARY_TIMEOUT = 5;

    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly string $apiUrl,
    ) {
    }

    public function apiUrl(): string
    {
        return rtrim($this->apiUrl, '/');
    }

    /** @return array{connectionId: string, secret: string, customer: array{name: string}} */
    public function register(string $key, string $storeUrl, string $instanceId): array
    {
        /** @var array{connectionId: string, secret: string, customer: array{name: string}} $registration */
        $registration = $this->call('POST', '/v1/channels/sylius/connect', ['json' => ['key' => $key, 'storeUrl' => $storeUrl, 'instanceId' => $instanceId]]);

        return $registration;
    }

    /** @return array{connectionId: string, status: string, account: ?string, markets: list<string>} */
    public function confirm(string $connectionId, string $secret): array
    {
        /** @var array{connectionId: string, status: string, account: ?string, markets: list<string>} $confirmation */
        $confirmation = $this->signed('POST', 'confirm', $connectionId, $secret);

        return $confirmation;
    }

    public function disconnect(string $connectionId, string $secret): void
    {
        $this->signed('POST', 'disconnect', $connectionId, $secret);
    }

    /**
     * @return array{
     *     products: array{accepted: int, refused: int, pending: int},
     *     lastPushedAt: ?string,
     *     recent: list<array{key: string, state: string, reasons: list<string>, pushedAt: string}>
     * }
     */
    public function summary(string $connectionId, string $secret): array
    {
        $answer = $this->signed('GET', 'summary', $connectionId, $secret, self::SUMMARY_TIMEOUT);
        $products = \is_array($answer['products'] ?? null) ? $answer['products'] : [];
        $recent = [];
        foreach (\is_array($answer['recent'] ?? null) ? $answer['recent'] : [] as $item) {
            if (!\is_array($item)) {
                continue;
            }
            $recent[] = [
                'key' => Scalar::string($item['key'] ?? ''),
                'state' => Scalar::string($item['state'] ?? ''),
                'reasons' => Scalar::strings($item['reasons'] ?? []),
                'pushedAt' => Scalar::string($item['pushedAt'] ?? ''),
            ];
        }

        return [
            'products' => [
                'accepted' => Scalar::int($products['accepted'] ?? 0),
                'refused' => Scalar::int($products['refused'] ?? 0),
                'pending' => Scalar::int($products['pending'] ?? 0),
            ],
            'lastPushedAt' => Scalar::nullableString($answer['lastPushedAt'] ?? null),
            'recent' => $recent,
        ];
    }

    /**
     * Signed over an empty body.
     *
     * @return array<string, mixed>
     */
    private function signed(string $method, string $action, string $connectionId, string $secret, int $timeout = self::TIMEOUT): array
    {
        $path = sprintf('/v1/channels/sylius/connections/%s/%s', rawurlencode($connectionId), $action);
        $requestUri = (parse_url($this->apiUrl(), \PHP_URL_PATH) ?? '') . $path;

        return $this->call($method, $path, [
            'headers' => RequestSignature::headers($secret, RequestSignature::STORE_TO_DYVER, $method, $requestUri, ''),
            'timeout' => $timeout,
        ]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return array<string, mixed>
     */
    private function call(string $method, string $path, array $options): array
    {
        $headers = $options['headers'] ?? [];
        $options['headers'] = (\is_array($headers) ? $headers : []) + ['User-Agent' => 'dyver-sylius-dyver-plugin/' . DyverSyliusDyverPlugin::VERSION];
        $options['timeout'] ??= self::TIMEOUT;
        $response = $this->httpClient->request($method, $this->apiUrl() . $path, $options);
        $status = $response->getStatusCode();
        /** @var array<string, mixed> $body */
        $body = '' === $response->getContent(false) ? [] : $response->toArray(false);
        if ($status >= 400) {
            throw new DyverRequestException(Scalar::string($body['detail'] ?? $body['title'] ?? sprintf('Dyver answered %d', $status)));
        }

        return $body;
    }
}
