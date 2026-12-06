<?php

declare(strict_types=1);

namespace Zenith\Tests\Domain;

use Zenith\Domain\Users\LoginThrottle;
use Zenith\Domain\Users\Permission;
use Zenith\Tests\TestCase;
use ZiraPHP\Orm\Connection;

final class LoginThrottleTest extends TestCase
{
    public function testKeysAreLockedOutAfterTooManyFailuresAndUnlockLater(): void
    {
        $throttle = new LoginThrottle($this->service(Connection::class), 3, 60);
        $key = LoginThrottle::key('a@example.test', '198.51.100.1');

        $throttle->hit($key, 1000);
        $throttle->hit($key, 1001);
        self::assertSame(0, $throttle->lockedFor($key, 1001));

        $throttle->hit($key, 1002);
        self::assertSame(60, $throttle->lockedFor($key, 1002));
        self::assertSame(0, $throttle->lockedFor($key, 1062));
        self::assertSame(0, $throttle->lockedFor(LoginThrottle::key('a@example.test', '198.51.100.2'), 1002));
    }

    public function testOldFailuresStopCounting(): void
    {
        $throttle = new LoginThrottle($this->service(Connection::class), 2, 60);
        $key = LoginThrottle::key('a@example.test', '198.51.100.1');

        $throttle->hit($key, 1000);
        $throttle->hit($key, 2000);

        self::assertSame(0, $throttle->lockedFor($key, 2000));
    }

    public function testKeysIgnoreEmailCase(): void
    {
        self::assertSame(LoginThrottle::key('A@Example.test ', '::1'), LoginThrottle::key('a@example.test', '::1'));
    }

    public function testTheWildcardPermissionAllowsEverything(): void
    {
        self::assertTrue(Permission::allows([Permission::ALL], Permission::PLUGINS_MANAGE));
        self::assertTrue(Permission::allows([Permission::USERS_MANAGE], Permission::USERS_MANAGE));
        self::assertFalse(Permission::allows([Permission::ADMIN_ACCESS], Permission::USERS_MANAGE));
    }
}
