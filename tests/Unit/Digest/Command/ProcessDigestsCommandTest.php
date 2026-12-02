<?php

declare(strict_types=1);

namespace App\Tests\Unit\Digest\Command;

use App\Digest\Command\ProcessDigestsCommand;
use App\Digest\Entity\DigestConfig;
use App\Digest\Message\GenerateDigestMessage;
use App\Digest\Repository\DigestConfigRepositoryInterface;
use App\User\Entity\User;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;

#[CoversClass(ProcessDigestsCommand::class)]
final class ProcessDigestsCommandTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string, string, bool}>
     */
    public static function provideSchedules(): iterable
    {
        yield 'never run' => ['0 8 * * *', null, '2026-12-02 07:00:00', true];
        yield 'daily, next run reached' => ['0 8 * * *', '2026-12-01 08:00:00', '2026-12-02 08:00:00', true];
        yield 'daily, next run ahead' => ['0 8 * * *', '2026-12-02 08:00:00', '2026-12-02 12:00:00', false];
        yield 'weekly, a week later' => ['0 9 * * 1', '2026-11-23 09:00:00', '2026-11-30 09:03:00', true];
        yield 'weekly, mid-week' => ['0 9 * * 1', '2026-11-30 09:00:00', '2026-12-02 09:00:00', false];
        yield 'invalid schedule' => ['not a cron', '2026-11-01 08:00:00', '2026-12-02 08:00:00', false];
    }

    #[DataProvider('provideSchedules')]
    public function testDispatchesOnlyDueDigests(string $schedule, ?string $lastRunAt, string $now, bool $due): void
    {
        $config = new DigestConfig('Daily', $schedule, new User('demo@localhost', 'x'), new \DateTimeImmutable('2026-01-01'));
        new \ReflectionProperty(DigestConfig::class, 'id')->setValue($config, 7);
        $config->setLastRunAt($lastRunAt === null ? null : new \DateTimeImmutable($lastRunAt));

        $repository = $this->createStub(DigestConfigRepositoryInterface::class);
        $repository->method('findEnabled')->willReturn([$config]);

        $bus = $this->createMock(MessageBusInterface::class);
        $bus->expects($due ? self::once() : self::never())
            ->method('dispatch')
            ->with(new GenerateDigestMessage(7))
            ->willReturnCallback(static fn (object $message): Envelope => new Envelope($message));

        $tester = new CommandTester(new ProcessDigestsCommand($repository, $bus, new MockClock($now)));

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString($due ? 'Dispatched 1 digest' : 'Dispatched 0 digest', $tester->getDisplay());
    }
}
