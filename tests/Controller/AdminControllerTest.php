<?php

namespace App\Tests\Controller;

use App\Tests\AppWebTestCase;

class AdminControllerTest extends AppWebTestCase
{
    public function testAdministrationIsClosedToOrdinaryUsers(): void
    {
        $this->loginAsUser();
        $this->client->request('GET', '/admin');

        self::assertResponseStatusCodeSame(403);
    }

    public function testAdministratorSeesAllUsers(): void
    {
        $this->loginAsAdmin();
        $crawler = $this->client->request('GET', '/admin');

        self::assertSame(
            ['reader', 'reader@example.com', 'editor', 'editor@example.com'],
            $crawler->filter('.admin-users li')->extract(['_text'])
        );
    }

    public function testCreateUser(): void
    {
        $this->loginAsAdmin();
        $this->client->request('GET', '/admin');
        $this->client->submitForm('Create', [
            'username' => 'third', 'firstname' => 'Third', 'lastname' => 'Person',
            'email' => 'third@example.com', 'password' => 'long-enough', 'role' => '0',
        ]);

        self::assertResponseRedirects('/admin');
        $this->client->followRedirect();
        $this->assertFlash('success', 'User created successfully');
        $this->client->request('GET', '/logout');
        $this->login('third@example.com', 'long-enough');
    }

    public function testCreateUserRefusesABadAddress(): void
    {
        $this->loginAsAdmin();
        $this->client->request('POST', '/admin/create', ['email' => 'nonsense', 'username' => 'x', 'password' => 'y']);

        $this->client->followRedirect();
        $this->assertFlash('error', 'Email is not valid');
        self::assertSame(2, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM user'));
    }

    public function testChangeRoleGivesAndTakesAccess(): void
    {
        foreach (['1' => 200, '0' => 403] as $role => $status) {
            $this->loginAsAdmin();
            $this->client->request('POST', '/user/role/'.$this->userId, ['role' => (string) $role]);
            self::assertResponseRedirects('/admin');
            $this->client->request('GET', '/logout');

            $this->loginAsUser();
            $this->client->request('GET', '/admin');
            self::assertResponseStatusCodeSame($status);
            $this->client->request('GET', '/logout');
        }
    }

    public function testDeleteOnlyUsersWithoutContent(): void
    {
        $this->loginAsAdmin();
        $this->client->request('GET', '/admin/delete/'.$this->userId);
        $this->client->followRedirect();
        $this->assertFlash('error', 'User cannot be deleted because it has posts or comments');

        $this->db()->executeStatement('DELETE FROM comment');
        $this->client->request('GET', '/admin/delete/'.$this->userId);
        $this->client->followRedirect();
        $this->assertFlash('success', 'User deleted successfully');
        self::assertFalse($this->db()->fetchOne('SELECT id FROM user WHERE id = ?', [$this->userId]));
    }

    public function testUnknownUserIsNotFound(): void
    {
        $this->loginAsAdmin();
        $this->client->request('GET', '/admin/delete/999999');

        self::assertResponseStatusCodeSame(404);
    }
}
