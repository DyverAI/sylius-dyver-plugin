<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Connection;

final class SecretBox
{
    private readonly string $key;

    public function __construct(string $kernelSecret)
    {
        $this->key = sodium_crypto_generichash('dyver-connection-secret' . $kernelSecret, '', \SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    public function seal(string $plain): string
    {
        $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce . sodium_crypto_secretbox($plain, $nonce, $this->key));
    }

    /** Null when the kernel secret changed since the connection was made; the store must connect again. */
    public function open(string $sealed): ?string
    {
        $raw = base64_decode($sealed, true);
        if (false === $raw || \strlen($raw) <= \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            return null;
        }
        $plain = sodium_crypto_secretbox_open(
            substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            $this->key,
        );

        return false === $plain ? null : $plain;
    }
}
