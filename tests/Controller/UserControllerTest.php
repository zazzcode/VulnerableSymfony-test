<?php

namespace App\Tests\Controller;

use App\Tests\AppWebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class UserControllerTest extends AppWebTestCase
{
    /** @var string[] */
    private array $pictures = [];

    public function testProfileShowsTheSignedInUser(): void
    {
        $this->loginAsUser();
        $crawler = $this->client->request('GET', '/user');

        self::assertSame(
            ['Username: reader', 'First name: Reader', 'Last name: Example', 'Email: reader@example.com', 'Is Admin: No'],
            $crawler->filter('.example-wrapper > ul li')->extract(['_text'])
        );
    }

    public function testChangePassword(): void
    {
        $this->loginAsUser();
        $this->client->request('POST', '/user/password/'.$this->userId, ['newPassword' => 'changed', 'confirmPassword' => 'changed']);
        self::assertResponseRedirects('/user');

        $this->client->request('GET', '/logout');
        $this->login('reader@example.com', 'changed');
    }

    public function testChangePasswordRefusesDifferentValues(): void
    {
        $this->loginAsUser();
        $this->client->request('POST', '/user/password/'.$this->userId, ['newPassword' => 'changed', 'confirmPassword' => 'other']);

        $this->client->followRedirect();
        $this->assertFlash('error', 'Passwords do not match');
    }

    public function testChangeEmailAndRefuseABadOne(): void
    {
        $this->loginAsUser();
        $this->client->request('POST', '/user/email/'.$this->userId, ['newEmail' => 'nonsense']);
        $this->client->followRedirect();
        $this->assertFlash('error', 'Emails is not valid');

        $this->client->request('POST', '/user/email/'.$this->userId, ['newEmail' => 'moved@example.com']);
        self::assertResponseRedirects('/user');
        self::assertSame('moved@example.com', $this->db()->fetchOne('SELECT email FROM user WHERE id = ?', [$this->userId]));
    }

    public function testEditNameAndAboutText(): void
    {
        $this->loginAsUser();
        $this->client->request('GET', '/user/edit/');
        $this->client->submitForm('Edit', ['firstname' => 'Ada', 'lastname' => 'Byron']);
        self::assertResponseRedirects('/user');

        $this->client->request('POST', '/user/about/', ['about' => 'Hello there']);
        self::assertResponseRedirects('/user');

        self::assertSame(
            ['firstname' => 'Ada', 'lastname' => 'Byron', 'about_me' => 'Hello there'],
            $this->db()->fetchAssociative('SELECT firstname, lastname, about_me FROM user WHERE id = ?', [$this->userId])
        );
    }

    public function testAvatarUploadAndRemoval(): void
    {
        $dir = static::getContainer()->getParameter('avatars_directory');
        $created = !is_dir($dir) && mkdir($dir, 0777, true);
        $this->loginAsUser();

        try {
            $this->client->request('POST', '/user/avatar/'.$this->userId, [], ['avatar' => $this->picture()]);
            self::assertResponseRedirects('/user');
            $name = (string) $this->db()->fetchOne('SELECT avatar FROM user WHERE id = ?', [$this->userId]);
            self::assertMatchesRegularExpression('/^[0-9a-f]{32}\.png$/', $name);
            self::assertFileExists($dir.'/'.$name);

            $this->client->request('GET', '/user/avatar/delete/'.$this->userId);
            self::assertResponseRedirects('/user');
            self::assertFileDoesNotExist($dir.'/'.$name);
        } finally {
            if (!empty($name) && is_file($dir.'/'.$name)) {
                unlink($dir.'/'.$name);
            }
            if ($created) {
                rmdir($dir);
            }
        }
    }

    public function testAvatarOfAnotherUserIsRefused(): void
    {
        $this->loginAsUser();
        $this->client->request('POST', '/user/avatar/'.$this->adminId, [], ['avatar' => $this->picture()]);

        $this->client->followRedirect();
        $this->assertFlash('error', 'You cannot change other users avatar');
        self::assertNull($this->db()->fetchOne('SELECT avatar FROM user WHERE id = ?', [$this->adminId]));
    }

    public function testAvatarUploadNeedsAFile(): void
    {
        $this->loginAsUser();
        $this->client->request('POST', '/user/avatar/'.$this->userId);

        $this->client->followRedirect();
        $this->assertFlash('error', 'Avatar cannot be empty');
    }

    protected function tearDown(): void
    {
        foreach ($this->pictures as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }
        parent::tearDown();
    }

    private function picture(): UploadedFile
    {
        $this->pictures[] = $path = tempnam(sys_get_temp_dir(), 'avatar');
        file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        return new UploadedFile($path, 'me.png', 'image/png', null, true);
    }
}
