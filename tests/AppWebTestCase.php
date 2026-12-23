<?php

namespace App\Tests;

use App\Entity\Comment;
use App\Entity\Post;
use App\Entity\User;
use App\Services\UserPref;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Starts every test with an empty database that holds two users and two posts.
 */
abstract class AppWebTestCase extends WebTestCase
{
    protected const USER_PASSWORD = 'reader-password';
    protected const ADMIN_PASSWORD = 'editor-password';

    protected KernelBrowser $client;
    protected int $userId;
    protected int $adminId;
    protected int $oldPostId;
    protected int $newPostId;

    protected function setUp(): void
    {
        // UserPref reads the cookie superglobal. Without a cookie it calls setcookie(),
        // which fails on the command line as soon as PHPUnit has printed something.
        $_COOKIE['USER_PREF'] = self::themeCookie('dark');

        $this->client = static::createClient();
        $em = static::getContainer()->get(EntityManagerInterface::class);

        $schema = new SchemaTool($em);
        $schema->dropDatabase();
        $schema->createSchema($em->getMetadataFactory()->getAllMetadata());

        $user = $this->newUser('reader', 'reader@example.com', self::USER_PASSWORD, false);
        $admin = $this->newUser('editor', 'editor@example.com', self::ADMIN_PASSWORD, true);
        $old = $this->newPost($admin, 'Older post', "First line\nSecond line", '2024-01-10 08:00:00');
        $new = $this->newPost($admin, 'Newer post', str_repeat('word ', 60), '2024-02-20 08:00:00');
        $comment = (new Comment())->setPost($old)->setAuthor($user)
            ->setContent('A plain comment')->setDate(new \DateTime('2024-03-05 08:00:00'));

        foreach ([$user, $admin, $old, $new, $comment] as $entity) {
            $em->persist($entity);
        }
        $em->flush();

        $this->userId = $user->getId();
        $this->adminId = $admin->getId();
        $this->oldPostId = $old->getId();
        $this->newPostId = $new->getId();

        // The first request uses the same entity manager. It must read from the database.
        $em->clear();
    }

    protected function tearDown(): void
    {
        unset($_COOKIE['USER_PREF']);
        parent::tearDown();
    }

    protected static function themeCookie(string $theme): string
    {
        $class = new \ReflectionClass(UserPref::class);
        $pref = $class->newInstanceWithoutConstructor();
        $class->getProperty('theme')->setValue($pref, $theme);

        return urlencode(base64_encode(serialize($pref)));
    }

    protected function login(string $email, string $password): void
    {
        $this->client->request('POST', '/login', ['email' => $email, 'password' => $password]);
        self::assertResponseRedirects('/');
    }

    protected function loginAsUser(): void
    {
        $this->login('reader@example.com', self::USER_PASSWORD);
    }

    protected function loginAsAdmin(): void
    {
        $this->login('editor@example.com', self::ADMIN_PASSWORD);
    }

    protected function db(): Connection
    {
        return static::getContainer()->get(Connection::class);
    }

    protected function assertServerError(string $message): void
    {
        self::assertResponseStatusCodeSame(500);
        self::assertStringContainsString($message, rawurldecode((string) $this->client->getResponse()->headers->get('X-Debug-Exception')));
    }

    protected function command(string $name): CommandTester
    {
        return new CommandTester((new Application(static::$kernel))->find($name));
    }

    protected function assertFlash(string $type, string $message): void
    {
        self::assertSelectorTextSame('.flash-'.$type, $message);
    }

    private function newUser(string $name, string $email, string $password, bool $admin): User
    {
        return (new User())->setUsername($name)->setEmail($email)->setPassword(md5($password))
            ->setFirstname(ucfirst($name))->setLastname('Example')
            ->setRoles($admin ? ['ROLE_ADMIN', 'ROLE_USER'] : ['ROLE_USER'])->setAdmin($admin);
    }

    private function newPost(User $author, string $title, string $content, string $date): Post
    {
        return (new Post())->setAuthor($author)->setTitle($title)->setContent($content)
            ->setDate(new \DateTime($date));
    }
}
