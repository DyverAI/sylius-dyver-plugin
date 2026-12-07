<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** The store's one link to Dyver. The secret is sealed with a key derived from the kernel secret. */
#[ORM\Entity]
#[ORM\Table(name: 'dyver_connection')]
class DyverConnection
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'connection_id', type: Types::STRING, length: 36)]
    private string $connectionId;

    #[ORM\Column(name: 'store_url', type: Types::STRING, length: 2048)]
    private string $storeUrl;

    #[ORM\Column(name: 'sealed_secret', type: Types::TEXT)]
    private string $sealedSecret;

    #[ORM\Column(name: 'customer_name', type: Types::STRING, length: 255)]
    private string $customerName;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $markets = [];

    #[ORM\Column(name: 'connected_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $connectedAt;

    #[ORM\Column(name: 'last_request_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastRequestAt = null;

    /** @param list<string> $markets */
    public function __construct(
        string $connectionId,
        string $storeUrl,
        string $sealedSecret,
        string $customerName,
        array $markets,
    ) {
        $this->connectionId = $connectionId;
        $this->storeUrl = $storeUrl;
        $this->sealedSecret = $sealedSecret;
        $this->customerName = $customerName;
        $this->markets = $markets;
        $this->connectedAt = new \DateTimeImmutable();
    }

    public function detachedCopy(): self
    {
        $copy = clone $this;
        $copy->id = null;

        return $copy;
    }

    public function getConnectionId(): string
    {
        return $this->connectionId;
    }

    public function getStoreUrl(): string
    {
        return $this->storeUrl;
    }

    public function getSealedSecret(): string
    {
        return $this->sealedSecret;
    }

    public function getCustomerName(): string
    {
        return $this->customerName;
    }

    /** @return list<string> */
    public function getMarkets(): array
    {
        return $this->markets;
    }

    public function getConnectedAt(): \DateTimeImmutable
    {
        return $this->connectedAt;
    }

    public function getLastRequestAt(): ?\DateTimeImmutable
    {
        return $this->lastRequestAt;
    }

    /** @param list<string> $markets */
    public function setMarkets(array $markets): void
    {
        $this->markets = $markets;
    }

    public function touch(\DateTimeImmutable $at): void
    {
        $this->lastRequestAt = $at;
    }
}
