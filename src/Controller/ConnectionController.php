<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Controller;

use Dyver\SyliusDyverPlugin\Catalog\DyverProducts;
use Dyver\SyliusDyverPlugin\Catalog\SellingLocales;
use Dyver\SyliusDyverPlugin\Connection\ConnectionStore;
use Dyver\SyliusDyverPlugin\Connection\DyverClient;
use Dyver\SyliusDyverPlugin\Connection\StoreIdentity;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Intl\Locales;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

final class ConnectionController extends AbstractController
{
    public function __construct(
        private readonly ConnectionStore $connections,
        private readonly DyverClient $dyver,
        private readonly DyverProducts $products,
        private readonly SellingLocales $sellingLocales,
        private readonly StoreIdentity $identity,
    ) {
    }

    public function show(Request $request): Response
    {
        $connection = $this->connections->current();
        [$stats, $statsError] = null === $connection ? [null, null] : $this->stats($connection->getConnectionId());

        return $this->render('@DyverSyliusDyverPlugin/admin/connection/index.html.twig', [
            'connection' => $connection,
            'languages' => null === $connection ? [] : $this->languages($connection->getMarkets()[0] ?? null),
            'stats' => $stats,
            'stats_error' => $statsError,
            'suggested_store_url' => $request->getSchemeAndHttpHost() . $request->getBasePath(),
            'dyver_url' => $this->dyver->apiUrl(),
        ]);
    }

    /** Register with the key, keep the secret, then confirm: Dyver calls the store back before trusting it. */
    public function connect(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('dyver_connect', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $key = trim((string) $request->request->get('key'));
        $storeUrl = rtrim(trim((string) $request->request->get('store_url')), '/');

        try {
            $registration = $this->dyver->register($key, $storeUrl, $this->identity->instanceId());
        } catch (\RuntimeException|HttpException $exception) {
            $this->addFlash('error', ['message' => 'dyver_sylius_dyver.connect_failed', 'parameters' => ['%reason%' => $exception->getMessage()]]);

            return $this->redirectToRoute('dyver_sylius_dyver_admin_connection');
        }

        $previous = $this->connections->current()?->detachedCopy();

        try {
            $connection = $this->connections->replace(
                $registration['connectionId'],
                $storeUrl,
                $registration['secret'],
                $registration['customer']['name'],
            );
            $confirmed = $this->dyver->confirm($registration['connectionId'], $registration['secret']);
            $this->connections->setMarkets($connection, $confirmed['markets']);
            $this->addFlash('success', ['message' => 'dyver_sylius_dyver.connected', 'parameters' => ['%customer%' => $registration['customer']['name']]]);
        } catch (\RuntimeException|HttpException $exception) {
            // Dyver keeps the old secret until a confirm succeeds, so the old connection still works.
            $this->connections->restore($previous);
            $this->addFlash('error', ['message' => 'dyver_sylius_dyver.connect_failed', 'parameters' => ['%reason%' => $exception->getMessage()]]);
        }

        return $this->redirectToRoute('dyver_sylius_dyver_admin_connection');
    }

    /**
     * Dyver keeps the push history; the store adds whether each product exists here and is enabled.
     *
     * @return array{0: ?array<string, mixed>, 1: ?string}
     */
    private function stats(string $connectionId): array
    {
        $secret = $this->connections->secret();
        if (null === $secret) {
            return [null, null];
        }

        try {
            $summary = $this->dyver->summary($connectionId, $secret);
        } catch (\RuntimeException|HttpException $exception) {
            return [null, $exception->getMessage()];
        }
        $local = $this->products->byCode(array_column($summary['recent'], 'key'));
        $recent = array_map(static fn (array $item): array => $item + ($local[$item['key']] ?? ['productId' => null, 'name' => null, 'enabled' => null]), $summary['recent']);

        return [['products' => $summary['products'], 'lastPushedAt' => $summary['lastPushedAt'], 'recent' => $recent], null];
    }

    /**
     * Dyver writes the main language and translates the others.
     *
     * @return list<array{code: string, name: string, main: bool}>
     */
    private function languages(?string $main): array
    {
        $codes = $this->sellingLocales->codes();
        usort($codes, static fn (string $a, string $b): int => [$a !== $main, $a] <=> [$b !== $main, $b]);

        return array_map(static fn (string $code): array => [
            'code' => $code,
            'name' => Locales::exists($code) ? Locales::getName($code, 'en') : $code,
            'main' => $code === $main,
        ], $codes);
    }

    public function disconnect(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('dyver_disconnect', (string) $request->request->get('_token'))) {
            throw $this->createAccessDeniedException();
        }
        $connection = $this->connections->current();
        $secret = $this->connections->secret();
        $this->connections->clear();
        $this->addFlash('success', 'dyver_sylius_dyver.disconnected');
        if (null !== $connection && null !== $secret) {
            try {
                $this->dyver->disconnect($connection->getConnectionId(), $secret);
            } catch (\RuntimeException|HttpException $exception) {
                $this->addFlash('warning', ['message' => 'dyver_sylius_dyver.disconnect_not_sent', 'parameters' => ['%reason%' => $exception->getMessage()]]);
            }
        }

        return $this->redirectToRoute('dyver_sylius_dyver_admin_connection');
    }
}
