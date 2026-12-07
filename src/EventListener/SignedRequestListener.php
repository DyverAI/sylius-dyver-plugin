<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\EventListener;

use Dyver\SyliusDyverPlugin\Connection\ConnectionStore;
use Dyver\SyliusDyverPlugin\Security\RequestSignature;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/** Guards every route that carries the `_dyver_signed` default. */
#[AsEventListener(event: KernelEvents::REQUEST, priority: 30)]
final class SignedRequestListener
{
    public function __construct(
        private readonly ConnectionStore $connections,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();
        if (!$event->isMainRequest() || true !== $request->attributes->get('_dyver_signed')) {
            return;
        }

        $secret = $this->connections->secret();
        if (null === $secret) {
            $event->setResponse(new JsonResponse(['error' => 'not_connected'], Response::HTTP_CONFLICT));

            return;
        }

        $requestId = (string) $request->headers->get(RequestSignature::REQUEST_ID_HEADER, '');
        $valid = RequestSignature::verify(
            $secret,
            (string) $request->headers->get(RequestSignature::TIMESTAMP_HEADER, ''),
            $requestId,
            (string) $request->headers->get(RequestSignature::SIGNATURE_HEADER, ''),
            $request->getMethod(),
            $request->getRequestUri(),
            $request->getContent(),
        );
        if (!$valid) {
            $event->setResponse(new JsonResponse(['error' => 'invalid_signature'], Response::HTTP_UNAUTHORIZED));

            return;
        }

        $seen = $this->cache->getItem('dyver_request_' . hash('sha256', $requestId));
        if ($seen->isHit()) {
            $event->setResponse(new JsonResponse(['error' => 'replayed_request'], Response::HTTP_UNAUTHORIZED));

            return;
        }
        $this->cache->save($seen->set(true)->expiresAfter(2 * RequestSignature::TOLERANCE_SECONDS));
        $this->connections->touch();
    }
}
