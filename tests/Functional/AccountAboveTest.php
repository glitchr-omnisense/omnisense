<?php

namespace App\Tests\Functional;

use App\Entity\User;
use Base\Database\Repository\Repositories;
use Doctrine\DBAL\Exception as DatabaseException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Nobody changes an account above theirs (omnibase's ProfileAccess).
 */
final class AccountAboveTest extends WebTestCase
{
    private KernelBrowser $client;

    /** @var array<string, User> an account of each level, by role */
    private array $accounts = [];

    protected function setUp(): void
    {
        $this->client = static::createClient([], ['HTTP_HOST' => 'localhost', 'HTTPS' => true]);
        $this->client->disableReboot();
        $this->makeAccounts();
    }

    /** The accounts, in a transaction tearDown() rolls back: the tests' database starts empty and stays so. */
    private function makeAccounts(): void
    {
        $doctrine = static::getContainer()->get('doctrine');
        try {
            $doctrine->getConnection()->beginTransaction();
        } catch (DatabaseException $e) {
            self::markTestSkipped('No test database (make database-test): '.$e->getMessage());
        }

        foreach (['ROLE_SUPERADMIN', 'ROLE_ADMIN'] as $role) {
            $name = strtolower(substr($role, 5)).'-'.bin2hex(random_bytes(3));
            $user = (new User())->setUsername($name)->setEmail($name.'@example.org')->setRoles([$role]);
            $user->setPlainPassword($name);
            $user->verify();
            $doctrine->getManager()->persist($user);
            $this->accounts[$role] = $user;
        }
        $doctrine->getManager()->flush();
    }

    /** What a test wrote leaves the database, and Doctrine's second-level cache. */
    protected function tearDown(): void
    {
        $doctrine = static::getContainer()->get('doctrine');
        while ($doctrine->getConnection()->isTransactionActive()) {
            $doctrine->getConnection()->rollBack();
            $doctrine->getManager()->getCache()?->evictEntityRegion(User::class);
        }
        parent::tearDown();
    }

    public function testAnAdministratorChangesNoSuperAdministrator(): void
    {
        $super = $this->accounts['ROLE_SUPERADMIN'];
        $email = $super->getEmail();
        $password = $super->getPassword();
        self::assertNotEmpty($password, 'the account has a password to keep');

        $admin = $this->accounts['ROLE_ADMIN'];
        $this->client->loginUser($admin, 'common');
        foreach (['GET', 'POST'] as $method) {
            $this->client->request($method, '/profile/'.$super->getId().'/edit/');
            self::assertSame(403, $this->client->getResponse()->getStatusCode(), $method);
        }

        // Their own stays theirs: the refusal is about the account above, not about the page.
        $this->client->followRedirects();
        $this->client->request('GET', '/profile/'.$admin->getId().'/edit/');
        self::assertResponseIsSuccessful();

        $after = static::getContainer()->get(Repositories::class)->of(User::class)->find($super->getId());
        self::assertSame([$email, $password], [$after->getEmail(), $after->getPassword()]);
    }
}
