<?php

namespace App\Tests\Controller;

use App\Tests\AppWebTestCase;

class LoginControllerTest extends AppWebTestCase
{
    public function testLoginAndLogout(): void
    {
        $this->loginAsUser();
        $this->client->request('GET', '/user');
        self::assertSelectorTextSame('h2', 'Hello reader');

        $this->client->request('GET', '/logout');
        self::assertResponseRedirects('http://localhost/');
        $this->client->request('GET', '/user');
        self::assertResponseRedirects('http://localhost/login');
    }

    /** @dataProvider wrongCredentials */
    public function testWrongCredentialsAreRefused(string $email, string $password): void
    {
        $this->client->request('POST', '/login', ['email' => $email, 'password' => $password]);

        self::assertResponseStatusCodeSame(200);
        $this->assertFlash('error', 'Invalid credentials');
        $this->client->request('GET', '/user');
        self::assertResponseRedirects('http://localhost/login');
    }

    public static function wrongCredentials(): array
    {
        return [
            'wrong password' => ['reader@example.com', 'wrong'],
            'unknown user' => ['nobody@example.com', self::USER_PASSWORD],
            'empty password' => ['reader@example.com', ''],
            'empty' => ['', ''],
        ];
    }

    public function testLoginWithoutFieldsFails(): void
    {
        $this->client->request('POST', '/login');

        $this->assertServerError('UserRepository::getUserLogin(): Argument #1 ($email) must be of type string, null given');
    }

    public function testSignedOutVisitorIsSentToLogin(): void
    {
        foreach (['/user', '/admin'] as $url) {
            $this->client->request('GET', $url);
            self::assertResponseRedirects('http://localhost/login');
        }
    }

    public function testRegisterCreatesAnOrdinaryUser(): void
    {
        $this->client->request('POST', '/register', self::registration());

        self::assertResponseRedirects('/login?message=User%20created%20successfully,%20please%20log%20in');
        $row = $this->db()->fetchAssociative('SELECT username, is_admin FROM user WHERE email = ?', ['new@example.com']);
        self::assertSame(['username' => 'newcomer', 'is_admin' => 0], $row);
        $this->login('new@example.com', 'long-enough');
    }

    /** @dataProvider refusedRegistrations */
    public function testRegisterRefusesBadInput(array $change, string $message): void
    {
        $this->client->request('POST', '/register', array_filter(array_merge(self::registration(), $change), 'is_string'));

        self::assertResponseRedirects('/register');
        $this->client->followRedirect();
        $this->assertFlash('error', $message);
        self::assertSame(2, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM user'));
    }

    public static function refusedRegistrations(): array
    {
        return [
            'bad email' => [['email' => 'not-an-address'], 'Email is not valid'],
            'missing email' => [['email' => null], 'Email is not valid'],
            'known email' => [['email' => 'reader@example.com'], 'Email is already in use'],
            'known name' => [['username' => 'reader'], 'Username is already in use'],
            'empty password' => [['password' => ''], 'Password cannot be empty'],
            'different passwords' => [['confirmPassword' => 'other'], 'Password and confirm password are not the same'],
        ];
    }

    private static function registration(): array
    {
        return ['email' => 'new@example.com', 'username' => 'newcomer', 'password' => 'long-enough', 'confirmPassword' => 'long-enough'];
    }
}
