<?php

namespace App\Tests\Controller;

use App\Tests\AppWebTestCase;
use Symfony\Component\Mailer\Event\SentMessageEvent;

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

    public function testTheWorkerDeliversTheQueuedMail(): void
    {
        $this->client->request('POST', '/reset', ['email' => ['reader@example.com']]);

        $sent = [];
        static::getContainer()->get('event_dispatcher')->addListener(SentMessageEvent::class, function (SentMessageEvent $event) use (&$sent): void {
            foreach ($event->getMessage()->getEnvelope()->getRecipients() as $recipient) {
                $sent[] = $recipient->getAddress();
            }
        });
        $worker = $this->command('messenger:consume');
        self::assertSame(0, $worker->execute(['receivers' => ['async'], '--limit' => 1, '--time-limit' => 20]));

        self::assertSame(['reader@example.com'], $sent);
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM messenger_messages WHERE delivered_at IS NULL'));
        self::assertSame(0, (int) $this->db()->fetchOne("SELECT COUNT(*) FROM messenger_messages WHERE queue_name = 'failed'"));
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

    /** The profile form stores any text as address. Symfony refuses to send mail to a broken one. */
    public function testStoredAddressThatCannotReceiveMail(): void
    {
        $this->db()->executeStatement('UPDATE user SET email = ? WHERE id = ?', ['a@b@example.com', $this->userId]);

        $this->client->request('POST', '/reset', ['email' => ['a@b@example.com']]);

        self::assertResponseRedirects('/reset');
        $this->client->followRedirect();
        $this->assertFlash('error', 'Email is not valid');
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM messenger_messages'));
        self::assertNull($this->db()->fetchOne('SELECT reset FROM user WHERE id = ?', [$this->userId]));
    }

    public function testNothingIsSentWhenOneOfSeveralAddressesIsBroken(): void
    {
        $this->client->request('POST', '/reset', ['email' => ['reader@example.com', 'a@b@example.com']]);

        self::assertResponseRedirects('/reset');
        self::assertSame(0, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM messenger_messages'));
        self::assertNull($this->db()->fetchOne('SELECT reset FROM user WHERE id = ?', [$this->userId]));
    }

    /** A wrong setting must not look like a mistake of the visitor. */
    public function testBrokenSenderSettingIsAnError(): void
    {
        $before = [$_ENV['MAILER_SENDER'], $_SERVER['MAILER_SENDER'] ?? null];
        $_ENV['MAILER_SENDER'] = $_SERVER['MAILER_SENDER'] = 'user-at-example.com';
        try {
            $this->client->request('POST', '/reset', ['email' => ['reader@example.com']]);
        } finally {
            [$_ENV['MAILER_SENDER'], $_SERVER['MAILER_SENDER']] = $before;
        }

        self::assertResponseStatusCodeSame(500);
        self::assertStringContainsString('user-at-example.com', rawurldecode((string) $this->client->getResponse()->headers->get('X-Debug-Exception')));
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
