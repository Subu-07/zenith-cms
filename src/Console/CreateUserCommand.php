<?php

declare(strict_types=1);

namespace Zenith\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Zenith\Domain\Exception\ValidationException;
use Zenith\Domain\Users\Permission;
use Zenith\Domain\Users\Role;
use Zenith\Domain\Users\User;
use Zenith\Domain\Users\UserService;

#[AsCommand(name: 'zenith:user:create', description: 'Create a user who can sign in to the admin panel')]
final class CreateUserCommand extends Command
{
    public function __construct(private readonly UserService $users)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Display name')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Email address used to sign in')
            ->addOption('role', null, InputOption::VALUE_REQUIRED, 'Role: ' . implode(', ', array_keys(Permission::DEFAULT_ROLES)), 'administrator')
            ->addOption('password', null, InputOption::VALUE_REQUIRED, 'Password (asked for when missing; avoid it on shared machines, it stays in shell history)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $user = self::createUser($this->users, $input, $io);

        return $user === null ? Command::FAILURE : Command::SUCCESS;
    }

    /** Shared with zenith:install. Asks for missing values when the input is interactive. */
    public static function createUser(UserService $users, InputInterface $input, SymfonyStyle $io): ?User
    {
        $roleName = self::option($input, 'role') ?? 'administrator';
        $role = Role::findByName($roleName);
        if ($role === null) {
            $io->error(sprintf('There is no "%s" role. Run "zenith:install" first, or choose another role.', $roleName));

            return null;
        }

        $name = self::option($input, 'name') ?? self::ask($input, $io, 'Name');
        $email = self::option($input, 'email') ?? self::ask($input, $io, 'Email address');
        $password = self::option($input, 'password') ?? self::ask($input, $io, 'Password', hidden: true);

        try {
            $user = $users->create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'role_id' => $role->id,
                'status' => User::STATUS_ACTIVE,
            ]);
        } catch (ValidationException $e) {
            $io->error(array_values($e->errors()));

            return null;
        }

        $io->success(sprintf('Created %s <%s> as %s.', $user->name, $user->email, $role->label));

        return $user;
    }

    private static function option(InputInterface $input, string $name): ?string
    {
        $value = $input->getOption($name);

        return is_string($value) && $value !== '' ? $value : null;
    }

    private static function ask(InputInterface $input, SymfonyStyle $io, string $question, bool $hidden = false): string
    {
        if (!$input->isInteractive()) {
            return '';
        }
        $answer = $hidden ? $io->askHidden($question) : $io->ask($question);

        return is_string($answer) ? $answer : '';
    }
}
