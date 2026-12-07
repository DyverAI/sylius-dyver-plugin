<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Catalog\Upsert;

use Sylius\Component\Core\Model\ProductImageInterface;
use Sylius\Component\Core\Model\ProductInterface;
use Sylius\Component\Core\Uploader\ImageUploaderInterface;
use Sylius\Resource\Factory\FactoryInterface;
use Symfony\Component\HttpFoundation\File\File;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpClientException;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Runs before the product's transaction so no lock waits on a slow link; an empty list leaves the images alone. */
final class ImageImporter
{
    private const MAX_BYTES = 15 * 1024 * 1024;

    private const IDLE_SECONDS = 10;

    private const IMAGE_SECONDS = 20;

    /** @param FactoryInterface<ProductImageInterface> $imageFactory */
    public function __construct(
        private readonly FactoryInterface $imageFactory,
        private readonly ImageUploaderInterface $uploader,
        private readonly HttpClientInterface $httpClient,
    ) {
    }

    /**
     * @param list<string> $urls
     *
     * @return array{0: list<ProductImageInterface>, 1: list<string>} the images, and what could not be imported
     */
    public function download(array $urls, Deadline $deadline): array
    {
        $urls = array_values(array_unique($urls));
        $problems = [];
        $images = [];
        foreach ($urls as $url) {
            if ($deadline->remaining() < 1) {
                $problems[] = sprintf('Image %s was skipped: the store ran out of time for images in this push. Push the product again to import it.', $url);

                continue;
            }

            try {
                $images[] = $this->fetch($url, $deadline);
            } catch (ImageRefused $refused) {
                $problems[] = sprintf('Image %s could not be imported: %s.', $url, $refused->getMessage());
            }
        }
        if ([] !== $problems && [] !== $images) {
            $this->discard($images);
            $images = [];
            $problems[] = 'The product kept the images it had, because not every image in the list could be downloaded.';
        }

        return [$images, $problems];
    }

    /** @param list<ProductImageInterface> $images */
    public function replace(ProductInterface $product, array $images): void
    {
        if ([] === $images) {
            return;
        }
        foreach ($product->getImages()->toArray() as $old) {
            $product->removeImage($old);
            if (null !== $old->getPath()) {
                $this->uploader->remove($old->getPath());
            }
        }
        foreach ($images as $index => $image) {
            if (0 === $index) {
                $image->setType('main');
            }
            $product->addImage($image);
            $this->uploader->upload($image);
        }
    }

    /** @param list<ProductImageInterface> $images */
    public function discard(array $images): void
    {
        foreach ($images as $image) {
            $file = $image->getFile()?->getPathname();
            if (null !== $file && is_file($file)) {
                unlink($file);
            }
        }
    }

    private function fetch(string $url, Deadline $deadline): ProductImageInterface
    {
        if (1 !== preg_match('#^https?://#i', $url)) {
            throw new ImageRefused('only http and https links are imported');
        }
        $path = tempnam(sys_get_temp_dir(), 'dyver');
        $handle = false === $path ? false : fopen($path, 'wb');
        if (false === $path || false === $handle) {
            throw new ImageRefused('the store has no room for a temporary file');
        }

        try {
            $response = $this->httpClient->request('GET', $url, [
                'timeout' => min(self::IDLE_SECONDS, $deadline->remaining()),
                'max_duration' => min(self::IMAGE_SECONDS, $deadline->remaining()),
                'max_redirects' => 3,
            ]);
            if (!str_starts_with($response->getHeaders()['content-type'][0] ?? '', 'image/')) {
                throw new ImageRefused('the link is not an image');
            }
            $size = 0;
            foreach ($this->httpClient->stream($response) as $chunk) {
                $content = $chunk->getContent();
                $size += \strlen($content);
                if ($size > self::MAX_BYTES) {
                    throw new ImageRefused('the image is larger than 15 MB');
                }
                fwrite($handle, $content);
            }
        } catch (HttpClientException) {
            // One answer for every failure, so the result cannot be used to map the store's network.
            fclose($handle);
            unlink($path);

            throw new ImageRefused('the link could not be downloaded');
        } catch (ImageRefused $refused) {
            fclose($handle);
            unlink($path);

            throw $refused;
        }
        fclose($handle);

        $image = $this->imageFactory->createNew();
        $image->setFile(new File($path));

        return $image;
    }
}
