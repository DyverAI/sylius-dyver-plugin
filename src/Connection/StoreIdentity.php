<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Connection;

use Doctrine\ORM\EntityManagerInterface;
use Dyver\SyliusDyverPlugin\Entity\DyverStore;

final class StoreIdentity
{
    public function __construct(private readonly EntityManagerInterface $entityManager)
    {
    }

    public function instanceId(): string
    {
        $store = $this->entityManager->getRepository(DyverStore::class)->findOneBy([], ['id' => 'ASC']);

        return $store?->getInstanceId() ?? $this->create();
    }

    private function create(): string
    {
        $instanceId = bin2hex(random_bytes(16));
        $this->entityManager->persist(new DyverStore($instanceId));
        $this->entityManager->flush();

        return $instanceId;
    }
}
