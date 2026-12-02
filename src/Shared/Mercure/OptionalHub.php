<?php

declare(strict_types=1);

namespace App\Shared\Mercure;

use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Jwt\TokenFactoryInterface;
use Symfony\Component\Mercure\ProtocolVersion;
use Symfony\Component\Mercure\Update;

/**
 * Decorates the Mercure hub: with an empty MERCURE_URL (the standalone app in desktop/standalone has no hub) updates
 * are dropped instead of failing one HTTP request per article, chat token and alert.
 */
final readonly class OptionalHub implements HubInterface
{
    public function __construct(
        private HubInterface $inner,
        private string $hubUrl,
    ) {
    }

    public function getPublicUrl(): string
    {
        return $this->inner->getPublicUrl();
    }

    public function getFactory(): ?TokenFactoryInterface
    {
        return $this->inner->getFactory();
    }

    public function publish(Update $update): string
    {
        if (trim($this->hubUrl) === '') {
            return '';
        }

        return $this->inner->publish($update);
    }

    public function getProtocolVersion(): ProtocolVersion
    {
        return $this->inner->getProtocolVersion();
    }

    public function getCookieName(): string
    {
        return $this->inner->getCookieName();
    }
}
