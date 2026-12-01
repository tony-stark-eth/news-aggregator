<?php

declare(strict_types=1);

namespace App\Tests\Unit\Source\Command;

use App\Digest\Entity\DigestConfig;
use App\Digest\Repository\DigestConfigRepositoryInterface;
use App\Shared\Entity\Category;
use App\Shared\Repository\CategoryRepositoryInterface;
use App\Source\Command\SeedDataCommand;
use App\Source\Entity\Source;
use App\Source\Repository\SourceRepositoryInterface;
use App\Source\Service\SourceFetchDispatcherInterface;
use App\User\Entity\User;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

// The repositories are shared mocks; each test sets expectations only on the ones it checks
#[AllowMockObjectsWithoutExpectations]
#[CoversClass(SeedDataCommand::class)]
#[UsesClass(Category::class)]
#[UsesClass(Source::class)]
#[UsesClass(User::class)]
#[UsesClass(DigestConfig::class)]
final class SeedDataCommandTest extends TestCase
{
    private MockObject&CategoryRepositoryInterface $categoryRepository;

    private Stub&SourceRepositoryInterface $sourceRepository;

    private MockObject&UserRepositoryInterface $userRepository;

    private MockObject&DigestConfigRepositoryInterface $digestConfigRepository;

    private Stub&UserPasswordHasherInterface $passwordHasher;

    /**
     * @var list<Source>
     */
    private array $savedSources = [];

    /**
     * @var list<int>
     */
    private array $fetchedSourceIds = [];

    protected function setUp(): void
    {
        $this->categoryRepository = $this->createMock(CategoryRepositoryInterface::class);
        $this->sourceRepository = $this->createStub(SourceRepositoryInterface::class);
        $this->userRepository = $this->createMock(UserRepositoryInterface::class);
        $this->digestConfigRepository = $this->createMock(DigestConfigRepositoryInterface::class);
        $this->passwordHasher = $this->createStub(UserPasswordHasherInterface::class);

        $this->sourceRepository->method('save')->willReturnCallback(function (Source $source): void {
            $this->savedSources[] = $source;
        });

        // Doctrine assigns the ids when the unit of work is flushed
        $this->categoryRepository->method('flush')->willReturnCallback(function (): void {
            foreach ($this->savedSources as $index => $source) {
                new \ReflectionProperty(Source::class, 'id')->setValue($source, $index + 1);
            }
        });
    }

    public function testCreatesNoAccountByDefault(): void
    {
        $this->userRepository->method('findFirst')->willReturn(null);
        $this->userRepository->expects(self::never())->method('save');
        $this->digestConfigRepository->expects(self::never())->method('save');

        $tester = $this->tester('prod');
        $status = $tester->execute([]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('Create one with app:create-admin', $this->display($tester));
    }

    public function testDigestConfigsBelongToTheExistingAccount(): void
    {
        $user = new User('me@example.org', 'hashed');
        $this->userRepository->method('findFirst')->willReturn($user);
        $this->userRepository->expects(self::never())->method('save');

        $owners = [];
        $this->digestConfigRepository->expects(self::atLeastOnce())->method('save')->willReturnCallback(
            static function (DigestConfig $config) use (&$owners): void {
                $owners[] = $config->getUser();
            },
        );

        $this->tester('prod')->execute([]);

        self::assertNotSame([], $owners);
        self::assertSame([$user], array_values(array_unique($owners, \SORT_REGULAR)));
    }

    public function testCreatesTheDemoAccountOnRequest(): void
    {
        $this->userRepository->method('findFirst')->willReturn(null);
        $this->passwordHasher->method('hashPassword')->willReturnCallback(
            static fn (User $user, string $password): string => 'hashed:' . $password,
        );

        $saved = null;
        $this->userRepository->expects(self::once())->method('save')->willReturnCallback(
            static function (User $user) use (&$saved): void {
                $saved = $user;
            },
        );
        $this->digestConfigRepository->expects(self::atLeastOnce())->method('save');

        $tester = $this->tester('dev');
        $status = $tester->execute([
            '--with-demo-user' => true,
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertInstanceOf(User::class, $saved);
        self::assertSame('demo@localhost', $saved->getEmail());
        self::assertSame('hashed:demo', $saved->getPassword());
        self::assertContains('ROLE_ADMIN', $saved->getRoles());
        self::assertStringContainsString('Created demo account: demo@localhost (password "demo")', $this->display($tester));
    }

    public function testTheDemoAccountDoesNotReplaceAnExistingAccount(): void
    {
        $this->userRepository->method('findFirst')->willReturn(new User('me@example.org', 'hashed'));
        $this->userRepository->expects(self::never())->method('save');
        $this->digestConfigRepository->expects(self::atLeastOnce())->method('save');

        $tester = $this->tester('dev');
        $tester->execute([
            '--with-demo-user' => true,
        ]);

        self::assertStringContainsString('An account already exists', $this->display($tester));
    }

    public function testRefusesTheDemoAccountInProduction(): void
    {
        $this->userRepository->expects(self::never())->method('save');
        $this->categoryRepository->expects(self::never())->method('save');
        $this->digestConfigRepository->expects(self::never())->method('save');

        $tester = $this->tester('prod');
        $status = $tester->execute([
            '--with-demo-user' => true,
        ]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('not created in production', $this->display($tester));
        self::assertSame([], $this->fetchedSourceIds);
    }

    public function testFetchesEveryNewSourceRightAway(): void
    {
        $this->userRepository->method('findFirst')->willReturn(null);

        $tester = $this->tester('prod');
        $tester->execute([]);

        self::assertNotSame([], $this->savedSources);
        self::assertSame(range(1, \count($this->savedSources)), $this->fetchedSourceIds);
        self::assertStringContainsString(
            sprintf('Fetching %d new sources now.', \count($this->savedSources)),
            $this->display($tester),
        );
    }

    public function testDoesNotFetchSourcesThatAlreadyExisted(): void
    {
        $category = new Category('Tech', 'tech', 1, '#000000');
        $this->categoryRepository->method('findBySlug')->willReturn($category);
        $this->sourceRepository->method('findByFeedUrl')->willReturnCallback(
            static fn (string $url): Source => new Source('Existing', $url, $category, new \DateTimeImmutable('2026-01-01')),
        );
        $this->userRepository->method('findFirst')->willReturn(null);

        $tester = $this->tester('prod');
        $tester->execute([]);

        self::assertSame([], $this->fetchedSourceIds);
        self::assertStringNotContainsString('new sources now', $this->display($tester));
    }

    /**
     * The output without the line breaks and block prefixes that SymfonyStyle adds.
     */
    private function display(CommandTester $tester): string
    {
        return (string) preg_replace(['/\s*\n\s*!?\s*/', '/ {2,}/'], ' ', $tester->getDisplay());
    }

    private function tester(string $environment): CommandTester
    {
        $dispatcher = $this->createStub(SourceFetchDispatcherInterface::class);
        $dispatcher->method('dispatch')->willReturnCallback(function (iterable $sources): int {
            $count = 0;
            foreach ($sources as $source) {
                self::assertInstanceOf(Source::class, $source);
                $id = $source->getId();
                self::assertNotNull($id, 'the sources are fetched after they are stored');
                $this->fetchedSourceIds[] = $id;
                ++$count;
            }

            return $count;
        });

        return new CommandTester(new SeedDataCommand(
            $this->categoryRepository,
            $this->sourceRepository,
            $this->userRepository,
            $this->digestConfigRepository,
            new MockClock('2026-12-01 10:00:00'),
            $this->passwordHasher,
            $dispatcher,
            $environment,
            'demo@localhost',
        ));
    }
}
