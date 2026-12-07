<?php

declare(strict_types=1);

namespace Tests\Dyver\SyliusDyverPlugin\Unit;

use Dyver\SyliusDyverPlugin\Security\RequestSignature;
use PHPUnit\Framework\TestCase;

final class RequestSignatureTest extends TestCase
{
    private const BODY = '{"locale":"en_US","items":[]}';

    public function testItMatchesTheVectorDyversSigningIsTestedAgainst(): void
    {
        self::assertSame(
            'ef82fe54042a83dfbf2351c427b55eb69bb73c6970f7224bf7dbd02bae220092',
            RequestSignature::sign('dyv_sec_test', RequestSignature::DYVER_TO_STORE, '1794300000', '00000000-0000-4000-8000-000000000000', 'POST', '/dyver/v1/products:upsert', self::BODY),
        );
    }

    public function testItRefusesATimestampOutsideFiveMinutes(): void
    {
        $signature = RequestSignature::sign('secret', RequestSignature::DYVER_TO_STORE, '1794300000', 'id', 'POST', '/dyver/v1/products:upsert', self::BODY);

        self::assertTrue(RequestSignature::verify('secret', '1794300000', 'id', $signature, 'POST', '/dyver/v1/products:upsert', self::BODY, 1794300300));
        self::assertFalse(RequestSignature::verify('secret', '1794300000', 'id', $signature, 'POST', '/dyver/v1/products:upsert', self::BODY, 1794300301));
    }

    public function testItRefusesAnAlteredBody(): void
    {
        $signature = RequestSignature::sign('secret', RequestSignature::DYVER_TO_STORE, '1794300000', 'id', 'POST', '/dyver/v1/products:upsert', self::BODY);

        self::assertFalse(RequestSignature::verify('secret', '1794300000', 'id', $signature, 'POST', '/dyver/v1/products:upsert', '{"locale":"de_DE","items":[]}', 1794300000));
    }
}
