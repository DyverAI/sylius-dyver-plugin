<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Security;

/**
 * HMAC-SHA256 over "{timestamp}\n{request id}\n{METHOD}\n{request URI}\n{body}", keyed per direction with
 * HMAC-SHA256(secret, direction), so a request signed for the store can never be replayed at Dyver.
 * Same scheme as Dyver's `store-plugin/signing.ts`; both are tested against one vector.
 */
final class RequestSignature
{
    public const TIMESTAMP_HEADER = 'X-Dyver-Timestamp';

    public const REQUEST_ID_HEADER = 'X-Dyver-Request-Id';

    public const SIGNATURE_HEADER = 'X-Dyver-Signature';

    public const DYVER_TO_STORE = 'dyver-to-store';

    public const STORE_TO_DYVER = 'store-to-dyver';

    public const TOLERANCE_SECONDS = 300;

    public static function sign(
        string $secret,
        string $direction,
        string $timestamp,
        string $requestId,
        string $method,
        string $requestUri,
        string $body,
    ): string {
        $key = hash_hmac('sha256', $direction, $secret, true);

        return hash_hmac('sha256', implode("\n", [$timestamp, $requestId, strtoupper($method), $requestUri, $body]), $key);
    }

    /** @return array<string, string> */
    public static function headers(string $secret, string $direction, string $method, string $requestUri, string $body): array
    {
        $timestamp = (string) time();
        $requestId = self::uuid();

        return [
            self::TIMESTAMP_HEADER => $timestamp,
            self::REQUEST_ID_HEADER => $requestId,
            self::SIGNATURE_HEADER => self::sign($secret, $direction, $timestamp, $requestId, $method, $requestUri, $body),
        ];
    }

    public static function verify(
        string $secret,
        string $timestamp,
        string $requestId,
        string $signature,
        string $method,
        string $requestUri,
        string $body,
        ?int $now = null,
    ): bool {
        if (!ctype_digit($timestamp) || '' === $requestId || 1 !== preg_match('/^[0-9a-f]{64}$/', $signature)) {
            return false;
        }
        if (abs(($now ?? time()) - (int) $timestamp) > self::TOLERANCE_SECONDS) {
            return false;
        }

        return hash_equals(self::sign($secret, self::DYVER_TO_STORE, $timestamp, $requestId, $method, $requestUri, $body), $signature);
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = \chr(\ord($bytes[6]) & 0x0f | 0x40);
        $bytes[8] = \chr(\ord($bytes[8]) & 0x3f | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
