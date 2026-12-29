<?php

namespace App\Tests\Functional;

use App\Entity\User;
use Doctrine\DBAL\Exception as DatabaseException;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * The passkeys (Face ID, a fingerprint, a security key), which omnibase serves without a line of configuration: the
 * sign-in page's button with what makes it work, and one added from the account's settings, never by a passer-by.
 */
final class PasskeysTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient([], ['HTTP_HOST' => 'localhost', 'HTTPS' => true]);
        $this->client->disableReboot();
    }

    /** An account, in a transaction tearDown() rolls back: the tests' database starts empty and stays so. */
    private function makeAccount(): User
    {
        $doctrine = static::getContainer()->get('doctrine');
        try {
            $doctrine->getConnection()->beginTransaction();
        } catch (DatabaseException $e) {
            self::markTestSkipped('No test database (make database-test): '.$e->getMessage());
        }

        $name = 'member-'.bin2hex(random_bytes(3));
        $user = (new User())->setUsername($name)->setEmail($name.'@example.org')->setRoles(['ROLE_USER']);
        $user->setPlainPassword($name);
        $user->verify();
        $doctrine->getManager()->persist($user);
        $doctrine->getManager()->flush();

        return $user;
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

    public function testTheSignInPageHasWhatItsButtonNeeds(): void
    {
        $page = $this->client->request('GET', '/login');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('button[data-passkey-login]');
        self::assertCount(1, $page->filter('script[src*="webauthn"]'), 'the script the button waits for');
        self::assertArrayHasKey('cancelledLogin', $this->json($page->filter('#passkey-messages')->text()));

        // What the button asks first: any passkey of this site, no account named.
        $this->client->jsonRequest('POST', '/login/passkey/options');
        self::assertResponseIsSuccessful();
        $options = $this->json((string) $this->client->getResponse()->getContent());
        self::assertSame('ok', $options['status']);
        self::assertNotEmpty($options['challenge']);
        self::assertEmpty($options['allowCredentials'] ?? []);

        // An answer that is none is refused in words, and signs nobody in.
        $this->client->jsonRequest('POST', '/login/passkey', ['id' => 'x']);
        self::assertResponseStatusCodeSame(401);
        self::assertSame('error', $this->json((string) $this->client->getResponse()->getContent())['status']);
    }

    public function testOneIsAddedByWhoIsSignedIn(): void
    {
        $this->client->jsonRequest('POST', '/settings/passkeys/register/options');
        self::assertFalse($this->client->getResponse()->isSuccessful(), 'nobody is signed in');

        $user = $this->makeAccount();
        $this->client->loginUser($user, 'common');
        $page = $this->client->request('GET', '/settings');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('button[data-passkey-register]');
        self::assertCount(1, $page->filter('script[src*="webauthn"]'), 'the script the button waits for');

        $this->client->jsonRequest('POST', '/settings/passkeys/register/options');
        self::assertResponseIsSuccessful();
        self::assertSame($user->getUserIdentifier(), $this->json((string) $this->client->getResponse()->getContent())['user']['name']);
    }

    /** @return array<string, mixed> */
    private function json(string $text): array
    {
        return json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
    }
}
