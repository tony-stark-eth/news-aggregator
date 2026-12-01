<?php

declare(strict_types=1);

namespace App\Tests\Integration\Article\Mercure;

use PHPUnit\Framework\Attributes\CoversNothing;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

/**
 * Publishes one update to the real hub with the configured address and signing secret.
 * MercurePublisherService swallows publish errors (a broken hub must not stop the pipeline),
 * so this is the place where an unreachable hub or a rejected token fails loudly (#246).
 */
#[CoversNothing]
final class HubPublishTest extends KernelTestCase
{
    public function testTheConfiguredHubAcceptsAnUpdate(): void
    {
        self::bootKernel();
        $hub = self::getContainer()->get(HubInterface::class);

        $id = $hub->publish(new Update('/articles/0/hub-check', '{"type":"hub-check"}'));

        self::assertNotSame('', $id);
    }
}
