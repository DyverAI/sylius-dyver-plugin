<?php

declare(strict_types=1);

namespace Tests\Dyver\SyliusDyverPlugin\Unit;

use Dyver\SyliusDyverPlugin\Catalog\Upsert\Deadline;
use Dyver\SyliusDyverPlugin\Catalog\Upsert\ImageImporter;
use PHPUnit\Framework\TestCase;
use Sylius\Component\Core\Model\ProductImage;
use Sylius\Component\Core\Model\ProductImageInterface;
use Sylius\Component\Core\Uploader\ImageUploaderInterface;
use Sylius\Resource\Factory\FactoryInterface;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

final class ImageImporterTest extends TestCase
{
    private const PUBLIC_IMAGE = 'http://93.184.215.14/shirt.png';

    /** @var list<string> */
    private array $requested = [];

    public function testItDownloadsAnImageFromAPublicAddress(): void
    {
        [$images, $problems] = $this->importer('image/png')->download([self::PUBLIC_IMAGE], Deadline::in(60));

        self::assertCount(1, $images);
        self::assertSame([], $problems);
        self::assertSame('png', file_get_contents((string) $images[0]->getFile()?->getPathname()));
    }

    /** @dataProvider internalLinks */
    public function testItNeverRequestsAnInternalAddress(string $url): void
    {
        [$images, $problems] = $this->importer('image/png')->download([$url], Deadline::in(60));

        self::assertSame([], $images);
        self::assertSame([], $this->requested);
        self::assertSame([sprintf('Image %s could not be imported: the link could not be downloaded.', $url)], $problems);
    }

    /** @return iterable<string, array{string}> */
    public static function internalLinks(): iterable
    {
        yield 'loopback' => ['http://127.0.0.1/a.png'];
        yield 'cloud metadata' => ['http://169.254.169.254/latest/meta-data/'];
        yield 'private network' => ['http://10.0.0.5:9200/'];
        yield 'IPv6 loopback' => ['http://[::1]/a.png'];
        yield 'localhost' => ['http://localhost/a.png'];
    }

    public function testARedirectToAnInternalAddressIsRefused(): void
    {
        $client = new MockHttpClient(function (string $method, string $url): MockResponse {
            $this->requested[] = $url;

            return new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location' => 'http://169.254.169.254/latest/meta-data/']]);
        });
        [$images, $problems] = $this->importerWith($client)->download([self::PUBLIC_IMAGE], Deadline::in(60));

        self::assertSame([], $images);
        self::assertSame([self::PUBLIC_IMAGE], $this->requested);
        self::assertStringContainsString('the link could not be downloaded', $problems[0]);
    }

    public function testItRefusesALinkThatIsNotAnImage(): void
    {
        [$images, $problems] = $this->importer('text/html')->download([self::PUBLIC_IMAGE], Deadline::in(60));

        self::assertSame([], $images);
        self::assertStringContainsString('the link is not an image', $problems[0]);
    }

    public function testItStopsDownloadingWhenThePushRunsOutOfTime(): void
    {
        [$images, $problems] = $this->importer('image/png')->download([self::PUBLIC_IMAGE], Deadline::in(0));

        self::assertSame([], $images);
        self::assertSame([], $this->requested);
        self::assertStringContainsString('ran out of time', $problems[0]);
    }

    private function importer(string $contentType): ImageImporter
    {
        return $this->importerWith(new MockHttpClient(function (string $method, string $url) use ($contentType): MockResponse {
            $this->requested[] = $url;

            return new MockResponse('png', ['response_headers' => ['Content-Type' => $contentType]]);
        }));
    }

    private function importerWith(MockHttpClient $client): ImageImporter
    {
        /** @var FactoryInterface<ProductImageInterface> $factory */
        $factory = new class() implements FactoryInterface {
            public function createNew(): ProductImageInterface
            {
                return new ProductImage();
            }
        };

        return new ImageImporter($factory, $this->createStub(ImageUploaderInterface::class), new NoPrivateNetworkHttpClient($client));
    }
}
