<?php

declare(strict_types=1);

namespace App\Tests\Unit\User\Command;

use App\User\Command\CreateAdminCommand;
use App\User\Entity\User;
use App\User\Repository\UserRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

#[CoversClass(CreateAdminCommand::class)]
#[UsesClass(User::class)]
final class CreateAdminCommandTest extends TestCase
{
    private const string PASSWORD = 'correct horse battery';

    private MockObject&UserRepositoryInterface $userRepository;

    private Stub&UserPasswordHasherInterface $passwordHasher;

    private CommandTester $tester;

    /**
     * @var list<string>
     */
    private array $hashedPasswords = [];

    private ?User $savedUser = null;

    private ?bool $savedFlush = null;

    protected function setUp(): void
    {
        $this->userRepository = $this->createMock(UserRepositoryInterface::class);
        $this->passwordHasher = $this->createStub(UserPasswordHasherInterface::class);
        $this->passwordHasher->method('hashPassword')->willReturnCallback(function (User $user, string $password): string {
            $this->hashedPasswords[] = $password;

            return 'hashed:' . $password;
        });

        $this->tester = new CommandTester(new CreateAdminCommand($this->userRepository, $this->passwordHasher, 'admin@example.com'));
    }

    public function testCreatesTheAccountWithThePasswordFromStandardInput(): void
    {
        $this->userRepository->expects(self::once())->method('findByEmail')->with('me@example.org')->willReturn(null);
        $this->expectSave();

        $this->tester->setInputs([self::PASSWORD]);
        $status = $this->tester->execute([
            'email' => 'me@example.org',
            '--password-stdin' => true,
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertInstanceOf(User::class, $this->savedUser);
        self::assertSame('me@example.org', $this->savedUser->getEmail());
        self::assertSame('hashed:' . self::PASSWORD, $this->savedUser->getPassword());
        self::assertContains('ROLE_ADMIN', $this->savedUser->getRoles());
        self::assertTrue($this->savedFlush);
        self::assertStringContainsString('Created the admin account me@example.org.', $this->tester->getDisplay());
    }

    public function testUsesAdminEmailWhenNoEmailIsGiven(): void
    {
        $this->userRepository->expects(self::once())->method('findByEmail')->with('admin@example.com')->willReturn(null);
        $this->expectSave();

        $this->tester->setInputs([self::PASSWORD]);
        $this->tester->execute([
            '--password-stdin' => true,
        ]);

        self::assertSame('admin@example.com', $this->savedUser?->getEmail());
    }

    public function testAcceptsALocalhostAddress(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(null);
        $this->expectSave();

        $this->tester->setInputs([self::PASSWORD]);
        $status = $this->tester->execute([
            'email' => 'demo@localhost',
            '--password-stdin' => true,
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame('demo@localhost', $this->savedUser?->getEmail());
    }

    public function testRejectsSomethingThatIsNotAnEmailAddress(): void
    {
        $this->userRepository->expects(self::never())->method('save');

        $this->tester->setInputs([self::PASSWORD]);
        $status = $this->tester->execute([
            'email' => 'admin',
            '--password-stdin' => true,
        ]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('"admin" is not an email address.', $this->tester->getDisplay());
    }

    public function testDoesNotOverwriteAnExistingAccount(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(new User('admin@example.com', 'old'));
        $this->userRepository->expects(self::never())->method('save');

        $this->tester->setInputs([self::PASSWORD]);
        $status = $this->tester->execute([
            '--password-stdin' => true,
        ]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('--reset-password', $this->tester->getDisplay());
        self::assertSame([], $this->hashedPasswords);
    }

    public function testResetsThePasswordOfAnExistingAccount(): void
    {
        $user = new User('admin@example.com', 'old');
        $user->setRoles(['ROLE_USER']);
        $this->userRepository->method('findByEmail')->willReturn($user);
        $this->expectSave();

        $this->tester->setInputs([self::PASSWORD]);
        $status = $this->tester->execute([
            '--password-stdin' => true,
            '--reset-password' => true,
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame($user, $this->savedUser);
        self::assertSame('hashed:' . self::PASSWORD, $user->getPassword());
        self::assertNotContains('ROLE_ADMIN', $user->getRoles(), 'a reset changes the password only');
        self::assertStringContainsString('New password set for admin@example.com.', $this->tester->getDisplay());
    }

    public function testCannotResetThePasswordOfAMissingAccount(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(null);
        $this->userRepository->expects(self::never())->method('save');

        $this->tester->setInputs([self::PASSWORD]);
        $status = $this->tester->execute([
            '--password-stdin' => true,
            '--reset-password' => true,
        ]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('There is no account "admin@example.com".', $this->tester->getDisplay());
    }

    public function testRejectsAShortPassword(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(null);
        $this->userRepository->expects(self::never())->method('save');

        $this->tester->setInputs([str_repeat('x', CreateAdminCommand::MIN_PASSWORD_LENGTH - 1)]);
        $status = $this->tester->execute([
            '--password-stdin' => true,
        ]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('at least 12 characters', $this->tester->getDisplay());
    }

    public function testAcceptsAPasswordOfTheMinimumLength(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(null);
        $this->expectSave();

        $this->tester->setInputs([str_repeat('ä', CreateAdminCommand::MIN_PASSWORD_LENGTH)]);
        $status = $this->tester->execute([
            '--password-stdin' => true,
        ]);

        self::assertSame(Command::SUCCESS, $status, 'the length counts characters, not bytes');
    }

    public function testStripsOnlyTheLineEndFromStandardInput(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(null);
        $this->expectSave();

        $this->tester->setInputs([" spaces count \r"]);
        $this->tester->execute([
            '--password-stdin' => true,
        ]);

        self::assertSame([' spaces count '], $this->hashedPasswords);
    }

    public function testFailsWithoutAPasswordOnStandardInput(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(null);
        $this->userRepository->expects(self::never())->method('save');

        $this->tester->setInputs(['']);
        $status = $this->tester->execute([
            '--password-stdin' => true,
        ]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('No password on standard input.', $this->tester->getDisplay());
    }

    public function testAsksForThePasswordTwice(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(null);
        $this->expectSave();

        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);
        $status = $this->tester->execute([], [
            'interactive' => true,
        ]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame([self::PASSWORD], $this->hashedPasswords);
        self::assertStringContainsString('Repeat the password', $this->tester->getDisplay());
    }

    public function testRefusesPasswordsThatDoNotMatch(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(null);
        $this->userRepository->expects(self::never())->method('save');

        $this->tester->setInputs([self::PASSWORD, self::PASSWORD . '!']);
        $status = $this->tester->execute([], [
            'interactive' => true,
        ]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('The passwords do not match.', $this->tester->getDisplay());
    }

    public function testRefusesAnEmptyAnswer(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(null);
        $this->userRepository->expects(self::never())->method('save');

        $this->tester->setInputs(['', '']);
        $status = $this->tester->execute([], [
            'interactive' => true,
        ]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('No password given.', $this->tester->getDisplay());
    }

    public function testNeedsATerminalOrStandardInput(): void
    {
        $this->userRepository->method('findByEmail')->willReturn(null);
        $this->userRepository->expects(self::never())->method('save');

        $status = $this->tester->execute([], [
            'interactive' => false,
        ]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('--password-stdin', $this->tester->getDisplay());
    }

    private function expectSave(): void
    {
        $this->userRepository->expects(self::once())->method('save')->willReturnCallback(
            function (User $user, bool $flush = false): void {
                $this->savedUser = $user;
                $this->savedFlush = $flush;
            },
        );
    }
}
