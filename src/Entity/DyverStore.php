<?php

declare(strict_types=1);

namespace Dyver\SyliusDyverPlugin\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/** Which store this is to Dyver. Outlives every connection, so a reconnect finds the store's templates again. */
#[ORM\Entity]
#[ORM\Table(name: 'dyver_store')]
class DyverStore
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: Types::INTEGER)]
    private ?int $id = null;

    #[ORM\Column(name: 'instance_id', type: Types::STRING, length: 64)]
    private string $instanceId;

    public function __construct(string $instanceId)
    {
        $this->instanceId = $instanceId;
    }

    public function getInstanceId(): string
    {
        return $this->instanceId;
    }
}
