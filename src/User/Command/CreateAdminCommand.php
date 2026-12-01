<?php

declare(strict_types=1);

namespace App\User\Command;

use App\User\Entity\User;
use App\User\Repository\UserRepositoryInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Creates the account a new installation signs in with, or sets a new password for it. The
 * password is typed in or read from standard input; there is no default password (#270).
 */
#[AsCommand(
    name: 'app:create-admin',
    description: 'Create the admin account, or set a new password for an existing one',
)]
final class CreateAdminCommand extends Command
{
    public const int MIN_PASSWORD_LENGTH = 12;

    /**
     * @param non-empty-string $defaultEmail
     */
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly string $defaultEmail,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::OPTIONAL, 'Email address to sign in with (default: ADMIN_EMAIL)')
            ->addOption('password-stdin', null, InputOption::VALUE_NONE, 'Read the password from standard input instead of asking for it')
            ->addOption('reset-password', null, InputOption::VALUE_NONE, 'Set a new password for an existing account');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = $this->email($input);
        if (filter_var($email, \FILTER_VALIDATE_EMAIL) === false && ! str_ends_with($email, '@localhost')) {
            $io->error(sprintf('"%s" is not an email address.', $email));

            return Command::INVALID;
        }

        $reset = $input->getOption('reset-password') === true;
        $user = $this->userRepository->findByEmail($email);
        $conflict = $this->conflict($email, $user, $reset);
        if ($conflict !== null) {
            $io->error($conflict);

            return Command::FAILURE;
        }

        $password = $input->getOption('password-stdin') === true
            ? $this->readPasswordFromStdin($input, $io)
            : $this->askPassword($input, $io);

        if ($password === null) {
            return Command::FAILURE;
        }

        if (mb_strlen($password) < self::MIN_PASSWORD_LENGTH) {
            $io->error(sprintf('The password needs at least %d characters.', self::MIN_PASSWORD_LENGTH));

            return Command::INVALID;
        }

        if (! $user instanceof User) {
            $user = $this->newAdmin($email);
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $password));
        $this->userRepository->save($user, flush: true);

        $io->success(sprintf($reset ? 'New password set for %s.' : 'Created the admin account %s.', $email));

        return Command::SUCCESS;
    }

    /**
     * @return non-empty-string
     */
    private function email(InputInterface $input): string
    {
        $email = $input->getArgument('email');

        return \is_string($email) && $email !== '' ? $email : $this->defaultEmail;
    }

    private function conflict(string $email, ?User $user, bool $reset): ?string
    {
        if ($user instanceof User && ! $reset) {
            return sprintf('The account "%s" already exists. Pass --reset-password to set a new password.', $email);
        }

        if (! $user instanceof User && $reset) {
            return sprintf('There is no account "%s".', $email);
        }

        return null;
    }

    /**
     * @param non-empty-string $email
     */
    private function newAdmin(string $email): User
    {
        $user = new User($email, '');
        $user->setRoles(['ROLE_ADMIN']);

        return $user;
    }

    private function readPasswordFromStdin(InputInterface $input, SymfonyStyle $io): ?string
    {
        $stream = $input instanceof StreamableInputInterface ? $input->getStream() : null;
        $line = fgets($stream ?? \STDIN);
        $password = $line === false ? '' : rtrim($line, "\r\n");

        if ($password === '') {
            $io->error('No password on standard input.');

            return null;
        }

        return $password;
    }

    private function askPassword(InputInterface $input, SymfonyStyle $io): ?string
    {
        if (! $input->isInteractive()) {
            $io->error('Run the command in a terminal to type the password, or pass --password-stdin.');

            return null;
        }

        $password = $io->askHidden(sprintf('Password (at least %d characters)', self::MIN_PASSWORD_LENGTH));
        $repeated = $io->askHidden('Repeat the password');

        if (! \is_string($password)) {
            $io->error('No password given.');

            return null;
        }

        if ($password !== $repeated) {
            $io->error('The passwords do not match.');

            return null;
        }

        return $password;
    }
}
