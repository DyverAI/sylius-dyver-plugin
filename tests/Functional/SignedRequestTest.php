<?php

declare(strict_types=1);

namespace Tests\Dyver\SyliusDyverPlugin\Functional;

use Dyver\SyliusDyverPlugin\Security\RequestSignature;

final class SignedRequestTest extends DyverTestCase
{
    public function testItServesASignedRequest(): void
    {
        $body = $this->signed('GET', '/dyver/v1/store');

        self::assertSame(200, $this->responseCode());
        self::assertSame('sylius', $body['platform']);
        self::assertSame('en_US', $body['defaultLanguage']);
        self::assertContains('en_US', $body['languages']);
    }

    public function testItRefusesAWrongSignature(): void
    {
        $headers = RequestSignature::headers('another-secret', RequestSignature::DYVER_TO_STORE, 'GET', '/dyver/v1/store', '');

        self::assertSame(['error' => 'invalid_signature'], $this->signed('GET', '/dyver/v1/store', null, $headers));
        self::assertSame(401, $this->responseCode());
    }

    public function testItRefusesARequestSignedForTheOtherDirection(): void
    {
        $headers = RequestSignature::headers(self::SECRET, RequestSignature::STORE_TO_DYVER, 'GET', '/dyver/v1/store', '');

        self::assertSame(['error' => 'invalid_signature'], $this->signed('GET', '/dyver/v1/store', null, $headers));
    }

    public function testItRefusesARequestSignedForAnotherQuery(): void
    {
        $headers = RequestSignature::headers(self::SECRET, RequestSignature::DYVER_TO_STORE, 'GET', '/dyver/v1/categories?language=en_US', '');

        self::assertSame(['error' => 'invalid_signature'], $this->signed('GET', '/dyver/v1/categories?language=de_DE', null, $headers));
    }

    public function testItRefusesAReplayedRequest(): void
    {
        $headers = RequestSignature::headers(self::SECRET, RequestSignature::DYVER_TO_STORE, 'GET', '/dyver/v1/store', '');

        $this->signed('GET', '/dyver/v1/store', null, $headers);
        self::assertSame(200, $this->responseCode());

        self::assertSame(['error' => 'replayed_request'], $this->signed('GET', '/dyver/v1/store', null, $headers));
        self::assertSame(401, $this->responseCode());
    }

    public function testItAnswersNotConnectedWithoutAConnection(): void
    {
        $this->connections()->clear();

        self::assertSame(['error' => 'not_connected'], $this->signed('GET', '/dyver/v1/store'));
        self::assertSame(409, $this->responseCode());
    }
}
