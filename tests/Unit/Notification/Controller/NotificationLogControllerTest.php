<?php

declare(strict_types=1);

namespace App\Tests\Unit\Notification\Controller;

use App\Notification\Controller\NotificationLogController;
use App\Notification\Repository\AlertRuleRepositoryInterface;
use App\Notification\Repository\NotificationLogRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Bundle\FrameworkBundle\Controller\ControllerHelper;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

#[CoversNothing]
final class NotificationLogControllerTest extends TestCase
{
    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function dsnProvider(): iterable
    {
        yield 'no DSN' => ['', false];
        yield 'null transport' => ['null://null', false];
        yield 'real transport' => ['telegram://token@default?channel=1', true];
    }

    #[DataProvider('dsnProvider')]
    public function testTellsTheTemplateWhetherANotifierIsConfigured(string $dsn, bool $expected): void
    {
        $logs = $this->createStub(NotificationLogRepositoryInterface::class);
        $logs->method('findRecent')->willReturn([]);
        $rules = $this->createStub(AlertRuleRepositoryInterface::class);
        $rules->method('findAll')->willReturn([]);

        $response = new Response('log');
        $helper = $this->createMock(ControllerHelper::class);
        $helper->expects(self::once())
            ->method('render')
            ->with('notification/index.html.twig', self::callback(
                static fn (array $context): bool => $context['hasNotifierDsn'] === $expected,
            ))
            ->willReturn($response);

        $controller = new NotificationLogController($helper, $logs, $rules, $dsn);

        self::assertSame($response, $controller(new Request()));
    }
}
