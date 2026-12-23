<?php

namespace App\Tests\Controller;

use App\Tests\AppWebTestCase;

class PasswordResetControllerTest extends AppWebTestCase
{
    public function testResetSendsAMailWithAWorkingLink(): void
    {
        $this->client->request('POST', '/reset', ['email' => ['reader@example.com']]);

        self::assertResponseStatusCodeSame(200);
        $this->assertFlash('success', 'Password reset link sent to your email');
        self::assertQueuedEmailCount(1);
        $mail = self::getMailerMessage();
        self::assertEmailHeaderSame($mail, 'To', 'reader@example.com');
        self::assertEmailHeaderSame($mail, 'Subject', 'Reset your password');
        self::assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM messenger_messages'));

        $token = $this->db()->fetchOne('SELECT reset FROM user WHERE id = ?', [$this->userId]);
        $link = '/reset/reader@example.com/'.$token;
        self::assertEmailHtmlBodyContains($mail, 'http://localhost'.$link);

        $this->client->request('POST', $link, ['password' => 'changed', 'confirmPassword' => 'changed']);
        self::assertResponseRedirects('/login');
        self::assertNull($this->db()->fetchOne('SELECT reset FROM user WHERE id = ?', [$this->userId]));
        $this->login('reader@example.com', 'changed');
    }

    /** @dataProvider refusedRequests */
    public function testResetRefusesBadInput(array $body, string $message): void
    {
        $this->client->request('POST', '/reset', $body);

        self::assertResponseRedirects('/reset');
        $this->client->followRedirect();
        $this->assertFlash('error', $message);
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM messenger_messages'));
    }

    public static function refusedRequests(): array
    {
        return [
            'missing' => [[], 'Email is required'],
            'unknown' => [['email' => ['nobody@example.com']], 'Email not found'],
        ];
    }

    public function testWrongTokenIsRefused(): void
    {
        $this->client->request('POST', '/reset/reader@example.com/wrong', ['password' => 'changed', 'confirmPassword' => 'changed']);

        self::assertResponseRedirects('/reset');
        $this->client->followRedirect();
        $this->assertFlash('error', 'Invalid reset link');
        $this->loginAsUser();
    }
}
