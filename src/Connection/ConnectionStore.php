<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Connection;

use Doctrine\ORM\EntityManagerInterface;
use Dyver\SyliusDyverPlugin\Entity\DyverConnection;

final class ConnectionStore
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly SecretBox $secretBox,
    ) {
    }

    public function current(): ?DyverConnection
    {
        return $this->entityManager->getRepository(DyverConnection::class)->findOneBy([], ['id' => 'DESC']);
    }

    public function secret(): ?string
    {
        $connection = $this->current();

        return null === $connection ? null : $this->secretBox->open($connection->getSealedSecret());
    }

    public function replace(
        string $connectionId,
        string $storeUrl,
        string $secret,
        string $customerName,
    ): DyverConnection {
        $this->clear();
        $connection = new DyverConnection($connectionId, $storeUrl, $this->secretBox->seal($secret), $customerName, []);
        $this->entityManager->persist($connection);
        $this->entityManager->flush();

        return $connection;
    }

    /** @param list<string> $markets */
    public function setMarkets(DyverConnection $connection, array $markets): void
    {
        $connection->setMarkets($markets);
        $this->entityManager->flush();
    }

    /** Puts back a detached copy of the connection a failed reconnect replaced, or leaves none. */
    public function restore(?DyverConnection $previous): void
    {
        $this->clear();
        if (null === $previous) {
            return;
        }
        $this->entityManager->persist($previous);
        $this->entityManager->flush();
    }

    public function clear(): void
    {
        $this->entityManager->createQuery(sprintf('DELETE FROM %s c', DyverConnection::class))->execute();
    }

    /** At most once a minute, so a busy push does not write the row on every request. */
    public function touch(): void
    {
        $connection = $this->current();
        $now = new \DateTimeImmutable();
        if (null === $connection || ($connection->getLastRequestAt()?->getTimestamp() ?? 0) > $now->getTimestamp() - 60) {
            return;
        }
        $connection->touch($now);
        $this->entityManager->flush();
    }
}
