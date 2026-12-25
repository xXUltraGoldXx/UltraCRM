<?php

namespace App\Tests\Integration;

use App\Entity\Contact;
use App\Entity\Deal;
use App\Entity\PermissionGroup;
use App\Entity\Tenant;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

final class SetupCommandTest extends IntegrationTestCase
{
    public function testAFreshInstallationGetsAnAdminWhoCanLogIn(): void
    {
        $tester = $this->command('app:setup');
        $tester->execute(['--company' => 'Beispiel Bau', '--password' => 'geheim-genug']);
        $tester->assertCommandIsSuccessful();

        $login = $this->anfrage('POST', '/api/login', null, ['username' => 'admin', 'password' => 'geheim-genug'], 'application/json');
        self::assertSame(200, $login->getStatusCode());

        $this->em->clear();
        $admin = $this->em->getRepository(User::class)->findOneBy(['username' => 'admin']);
        self::assertSame('beispiel-bau', $admin->getTenant()?->getSlug());
        self::assertContains('ROLE_ADMIN', $admin->getRoles());
        self::assertNotContains('ROLE_SUPERADMIN', $admin->getRoles());
        self::assertCount(4, $this->em->getRepository(PermissionGroup::class)->findAll());
    }

    public function testASecondRunChangesNothing(): void
    {
        $this->command('app:setup')->execute(['--password' => 'geheim-genug']);
        $tester = $this->command('app:setup');
        $tester->execute(['--username' => 'zweiter', '--password' => 'geheim-genug']);

        $tester->assertCommandIsSuccessful();
        self::assertSame(1, $this->em->getRepository(User::class)->count([]));
        self::assertSame(1, $this->em->getRepository(Tenant::class)->count([]));
    }

    public function testAShortPasswordIsRefused(): void
    {
        $tester = $this->command('app:setup');
        $tester->execute(['--password' => 'kurz']);

        self::assertSame(2, $tester->getStatusCode());
        self::assertSame(0, $this->em->getRepository(User::class)->count([]));
    }

    public function testAGeneratedPasswordIsShownAndWorks(): void
    {
        $tester = $this->command('app:setup');
        $tester->execute([]);

        self::assertSame(1, preg_match('/angezeigt\): ([0-9a-f]{18})/', $tester->getDisplay(), $treffer));
        $login = $this->anfrage('POST', '/api/login', null, ['username' => 'admin', 'password' => $treffer[1]], 'application/json');
        self::assertSame(200, $login->getStatusCode());
    }

    public function testASuperadminHasNoTenant(): void
    {
        $tester = $this->command('app:setup');
        $tester->execute(['--superadmin' => true, '--username' => 'plattform', '--password' => 'geheim-genug']);

        $tester->assertCommandIsSuccessful();
        $user = $this->em->getRepository(User::class)->findOneBy(['username' => 'plattform']);
        self::assertNull($user->getTenant());
        self::assertContains('ROLE_SUPERADMIN', $user->getRoles());
    }

    public function testAPlatformAccountDoesNotReuseTheAdminPassword(): void
    {
        $_SERVER['CRM_ADMIN_PASSWORD'] = 'aus-der-umgebung';

        try {
            $tester = $this->command('app:setup');
            $tester->execute(['--superadmin' => true, '--username' => 'plattform']);
        } finally {
            unset($_SERVER['CRM_ADMIN_PASSWORD']);
        }

        self::assertStringContainsString('nur einmal angezeigt', $tester->getDisplay());
    }

    public function testDemoDataIsLoadedOnlyOnce(): void
    {
        $this->command('app:setup')->execute(['--password' => 'geheim-genug']);

        $this->command('app:demo:laden')->execute([]);
        $this->command('app:demo:laden')->execute([]);

        self::assertSame(10, $this->em->getRepository(Contact::class)->count([]));
        self::assertSame(8, $this->em->getRepository(Deal::class)->count([]));
    }

    public function testDemoDataNeedsATenant(): void
    {
        $tester = $this->command('app:demo:laden');
        $tester->execute([]);

        self::assertSame(1, $tester->getStatusCode());
    }

    private function command(string $name): CommandTester
    {
        $this->em->clear();

        return new CommandTester((new Application(self::$kernel))->find($name));
    }
}
