<?php

declare(strict_types=1);

namespace Zenith\Tests\Console;

use Symfony\Component\Console\Tester\CommandTester;
use Zenith\Console\CreateUserCommand;
use Zenith\Console\InstallCommand;
use Zenith\Domain\Users\User;
use Zenith\Tests\TestCase;

final class InstallCommandTest extends TestCase
{
    public function testInstallCreatesTheFirstAdministrator(): void
    {
        $tester = new CommandTester($this->service(InstallCommand::class));

        $tester->execute([
            '--name' => 'Ada',
            '--email' => 'ada@example.test',
            '--password' => 'a-long-password',
        ], ['interactive' => false]);

        $tester->assertCommandIsSuccessful();
        $user = User::with('role')->find(1);
        self::assertInstanceOf(User::class, $user);
        self::assertSame('ada@example.test', $user->email);
        self::assertSame('administrator', $user->roleModel()?->name);
    }

    public function testInstallingAgainChangesNothing(): void
    {
        $this->createUser();
        $tester = new CommandTester($this->service(InstallCommand::class));

        $tester->execute([], ['interactive' => false]);

        $tester->assertCommandIsSuccessful();
        self::assertStringContainsString('already up to date', $tester->getDisplay());
        self::assertSame(1, User::query()->count());
    }

    public function testCreateUserReportsInvalidInput(): void
    {
        $tester = new CommandTester($this->service(CreateUserCommand::class));

        $tester->execute(['--name' => 'Bob', '--email' => 'not-an-email', '--password' => 'x', '--role' => 'editor'], ['interactive' => false]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('Enter a valid email address.', $tester->getDisplay());
        self::assertSame(0, User::query()->count());
    }

    public function testCreateUserRejectsUnknownRoles(): void
    {
        $tester = new CommandTester($this->service(CreateUserCommand::class));

        $tester->execute(['--role' => 'overlord'], ['interactive' => false]);

        self::assertSame(1, $tester->getStatusCode());
        self::assertStringContainsString('There is no "overlord" role', $tester->getDisplay());
    }
}
