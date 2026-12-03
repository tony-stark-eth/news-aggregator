<?php

declare(strict_types=1);

namespace App\Shared\AI\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One completion call of the failover chain: which model, how long it took, whether it answered.
 * Written with a plain insert (ModelCallRepository::add), so recording never flushes other entities.
 */
#[ORM\Entity]
#[ORM\Table(name: 'model_call')]
#[ORM\Index(name: 'idx_model_call_called_at', columns: ['called_at'])]
class ModelCall
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    public function __construct(
        #[ORM\Column(length: 255)]
        private string $model,
        #[ORM\Column(type: Types::INTEGER)]
        private int $durationMs,
        #[ORM\Column]
        private bool $succeeded,
        #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
        private \DateTimeImmutable $calledAt,
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getDurationMs(): int
    {
        return $this->durationMs;
    }

    public function isSucceeded(): bool
    {
        return $this->succeeded;
    }

    public function getCalledAt(): \DateTimeImmutable
    {
        return $this->calledAt;
    }
}
