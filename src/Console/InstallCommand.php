<?php

declare(strict_types=1);

namespace Zenith\Console;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Zenith\Domain\Users\User;
use Zenith\Domain\Users\UserService;
use Zenith\Infrastructure\Install\Installer;

/**
 * Sets up the database and the first administrator. Safe to run again: it
 * only applies new migrations and adds missing default roles.
 */
#[AsCommand(name: 'zenith:install', description: 'Create the database tables, default roles and the first administrator')]
final class InstallCommand extends Command
{
    public function __construct(
        private readonly Installer $installer,
        private readonly UserService $users,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Administrator name')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Administrator email address')
            ->addOption('password', null, InputOption::VALUE_REQUIRED, 'Administrator password (asked for when missing)')
            ->addOption('role', null, InputOption::VALUE_REQUIRED, 'Role of the first user', 'administrator');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Installing Zenith CMS');

        ['migrations' => $ran, 'roles' => $created] = $this->installer->migrate();
        $io->writeln($ran === []
            ? 'Database: already up to date.'
            : sprintf('Database: applied %d migration%s.', count($ran), count($ran) === 1 ? '' : 's'));
        $io->writeln($created === [] ? 'Roles: already present.' : 'Roles: created ' . implode(', ', $created) . '.');

        if (User::query()->count() > 0) {
            $this->installer->markInstalled();
            $io->success('Zenith CMS is installed. Sign in at /admin.');

            return Command::SUCCESS;
        }

        $io->section('First administrator');
        if (CreateUserCommand::createUser($this->users, $input, $io) === null) {
            $io->note('Create the administrator later with "vendor/bin/zira zenith:user:create".');

            return Command::FAILURE;
        }

        $this->installer->markInstalled();
        $io->success('Zenith CMS is installed. Run "composer serve" and sign in at http://localhost:8080/admin.');

        return Command::SUCCESS;
    }
}
