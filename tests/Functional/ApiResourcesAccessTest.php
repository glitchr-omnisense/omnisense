<?php

namespace App\Tests\Functional;

use ApiPlatform\Metadata\Resource\Factory\ResourceMetadataCollectionFactoryInterface;
use App\Entity\User;
use Base\Database\Repository\Repositories;
use Base\Entity\Thread;
use Base\Entity\User as BaseUser;
use Doctrine\DBAL\Exception as DatabaseException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Routing\Route;

/**
 * API Platform's operations are reserved to the super-administrator (config/packages/api_platform.yaml,
 * defaults.security). Every operation the router knows is asked, so a resource added later is covered too.
 */
final class ApiResourcesAccessTest extends WebTestCase
{
    private KernelBrowser $client;

    /** @var array<string, User> an account of each level, by role */
    private array $accounts = [];

    /** @var array<class-string, int> the record of each resource to ask for */
    private array $ids = [];

    protected function setUp(): void
    {
        $this->client = static::createClient([], ['HTTP_HOST' => 'localhost', 'HTTPS' => true]);
        $this->client->disableReboot();
    }

    /** What a test wrote leaves the database, and Doctrine's second-level cache. */
    protected function tearDown(): void
    {
        $doctrine = static::getContainer()->get('doctrine');
        while ($doctrine->getConnection()->isTransactionActive()) {
            $doctrine->getConnection()->rollBack();
            $doctrine->getManager()->getCache()?->evictEntityRegion(User::class);
            $doctrine->getManager()->getCache()?->evictEntityRegion(Thread::class);
        }
        parent::tearDown();
    }

    /** Read from the configuration: this one runs without a database too, as the site's build does. */
    public function testEveryOperationAsksForTheSuperAdministrator(): void
    {
        $resources = static::getContainer()->get(ResourceMetadataCollectionFactoryInterface::class);
        $routes = $this->routes();
        foreach ($routes as $route) {
            $operation = $resources->create($route->getDefault('_api_resource_class'))->getOperation($route->getDefault('_api_operation_name'));
            self::assertSame("is_granted('ROLE_SUPERADMIN')", $operation->getSecurity(), (string) $operation->getName());
        }
        // Accounts and threads, five operations each: the router still knows them.
        self::assertGreaterThanOrEqual(10, \count($routes));
    }

    public function testNoOperationAnswersAVisitor(): void
    {
        $this->makeRecords();
        $this->assertEveryOperationIsRefused([302, 401, 403], 'a visitor');
    }

    public function testNoOperationAnswersAnAccountBelowTheSuperAdministrator(): void
    {
        $this->makeRecords();
        foreach (['ROLE_USER', 'ROLE_STAFF', 'ROLE_ADMIN'] as $role) {
            $this->client->loginUser($this->accounts[$role], 'common');
            $this->assertEveryOperationIsRefused([403], $role);
        }
    }

    public function testTheSuperAdministratorIsAnswered(): void
    {
        $this->makeRecords();
        $this->client->loginUser($this->accounts['ROLE_SUPERADMIN'], 'common');
        $asked = 0;
        foreach ($this->operations() as [$method, $uri]) {
            if ('GET' !== $method) {
                continue;
            }
            $this->client->request($method, $uri, [], [], ['HTTP_ACCEPT' => 'application/ld+json']);
            self::assertResponseIsSuccessful($uri);
            self::assertStringNotContainsString('public', (string) $this->client->getResponse()->headers->get('Cache-Control'), "$uri is nobody else's to cache");
            ++$asked;
        }
        // The list and one record of each resource.
        self::assertGreaterThanOrEqual(4, $asked);
    }

    /** The accounts and a thread, in a transaction tearDown() rolls back: the tests' database starts empty and stays so. */
    private function makeRecords(): void
    {
        $doctrine = static::getContainer()->get('doctrine');
        try {
            $doctrine->getConnection()->beginTransaction();
        } catch (DatabaseException $e) {
            self::markTestSkipped('No test database (make database-test): '.$e->getMessage());
        }

        $manager = $doctrine->getManager();
        foreach (['ROLE_SUPERADMIN', 'ROLE_ADMIN', 'ROLE_STAFF', 'ROLE_USER'] as $role) {
            $name = strtolower(substr($role, 5)).'-'.bin2hex(random_bytes(3));
            $user = (new User())->setUsername($name)->setEmail($name.'@example.org')->setRoles([$role]);
            $user->setPlainPassword($name);
            $user->verify();
            $manager->persist($user);
            $this->accounts[$role] = $user;
        }
        $thread = new Thread(null, null, 'A thread to ask for');
        $manager->persist($thread);
        $manager->flush();

        // The member's own record: it is refused to them as well.
        $this->ids = [BaseUser::class => $this->accounts['ROLE_USER']->getId(), Thread::class => $thread->getId()];
    }

    /** @param list<int> $refusals */
    private function assertEveryOperationIsRefused(array $refusals, string $who): void
    {
        $asked = 0;
        foreach ($this->operations() as [$method, $uri]) {
            $before = $this->rows();
            $this->client->request($method, $uri, [], [], ['HTTP_ACCEPT' => 'application/ld+json', 'CONTENT_TYPE' => 'PATCH' === $method ? 'application/merge-patch+json' : 'application/ld+json'], 'GET' === $method ? null : '{}');
            self::assertContains($this->client->getResponse()->getStatusCode(), $refusals, "$method $uri, $who");
            self::assertSame($before, $this->rows(), "$method $uri writes nothing, $who");
            ++$asked;
        }
        self::assertGreaterThanOrEqual(10, $asked);
    }

    /**
     * Every operation of every API Platform resource, on a record that exists.
     *
     * @return list<array{string, string}>
     */
    private function operations(): array
    {
        $operations = [];
        foreach ($this->routes() as $route) {
            $class = $route->getDefault('_api_resource_class');
            $uri = str_replace('.{_format}', '', $route->getPath());
            if (str_contains($uri, '{id}')) {
                self::assertArrayHasKey($class, $this->ids, "a new API resource: name a record of $class to ask for");
                $uri = str_replace('{id}', (string) $this->ids[$class], $uri);
            }
            foreach ($route->getMethods() as $method) {
                $operations[] = [$method, $uri];
            }
        }

        return $operations;
    }

    /** @return list<Route> the routes of the resources, API Platform's own pages aside */
    private function routes(): array
    {
        return array_values(array_filter(
            iterator_to_array(static::getContainer()->get('router')->getRouteCollection()),
            static fn (Route $route) => str_starts_with($route->getPath(), '/api/') && !str_starts_with($route->getDefault('_api_resource_class') ?? 'ApiPlatform\\', 'ApiPlatform\\'),
        ));
    }

    /** @return array<string, int> */
    private function rows(): array
    {
        $repositories = static::getContainer()->get(Repositories::class);

        return ['accounts' => $repositories->of(User::class)->count([]), 'threads' => $repositories->of(Thread::class)->count([])];
    }
}
