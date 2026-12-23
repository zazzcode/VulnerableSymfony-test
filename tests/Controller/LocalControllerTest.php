<?php

namespace App\Tests\Controller;

use App\Tests\AppWebTestCase;

class LocalControllerTest extends AppWebTestCase
{
    public function testLocalRequestSeesTheLists(): void
    {
        $this->client->request('GET', '/local/users');
        self::assertSame(
            "List of users:\n\n{$this->userId} | User | reader | reader@example.com\n{$this->adminId} | Administrator | editor | editor@example.com\n",
            $this->client->getResponse()->getContent()
        );

        $this->client->request('GET', '/local/posts');
        self::assertStringContainsString('Older post | 2024-01-10 08:00:00 | editor', $this->client->getResponse()->getContent());
    }

    /** @dataProvider paths */
    public function testOtherAddressesAreRefused(string $path): void
    {
        $this->client->request('GET', $path, [], [], ['REMOTE_ADDR' => '192.0.2.10']);

        self::assertResponseStatusCodeSame(403);
        self::assertSame('Access denied', $this->client->getResponse()->getContent());
    }

    /** @dataProvider paths */
    public function testForwardedHeaderDoesNotOpenThem(string $path): void
    {
        $this->client->request('GET', $path, [], [], ['REMOTE_ADDR' => '192.0.2.10', 'HTTP_X_FORWARDED_FOR' => '127.0.0.1']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testPromoteWorksOnlyForLocalRequests(): void
    {
        $isAdmin = fn (): int => (int) $this->db()->fetchOne('SELECT is_admin FROM user WHERE id = ?', [$this->userId]);

        $this->client->request('GET', '/local/promote/'.$this->userId, [], [], ['REMOTE_ADDR' => '192.0.2.10']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(0, $isAdmin());

        $this->client->request('GET', '/local/promote/'.$this->userId);
        self::assertSame('User promoted', $this->client->getResponse()->getContent());
        self::assertSame(1, $isAdmin());
    }

    public static function paths(): array
    {
        return [['/local/'], ['/local/users'], ['/local/posts']];
    }
}
