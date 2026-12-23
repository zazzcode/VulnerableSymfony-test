<?php

namespace App\Tests\Controller;

use App\Tests\AppWebTestCase;

class BlogControllerTest extends AppWebTestCase
{
    public function testHomeListsPostsNewestFirst(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['Newer post', 'Older post'], $crawler->filter('.article h2')->extract(['_text']));
        self::assertSame('Published on 20/02/2024', trim($crawler->filter('.article p')->eq(1)->text()));
    }

    public function testHomeShortensLongPosts(): void
    {
        $crawler = $this->client->request('GET', '/');

        $text = $crawler->filter('.article')->first()->filter('p')->eq(2)->text(null, false);
        self::assertSame(150, mb_strlen($text));
        self::assertStringEndsWith('...', $text);
    }

    public function testThemeComesFromTheCookie(): void
    {
        $crawler = $this->client->request('GET', '/');

        self::assertStringEndsWith('/dark.css', $crawler->filter('link[rel=stylesheet]')->first()->attr('href'));
    }

    public function testPostPageShowsPostAndComments(): void
    {
        $crawler = $this->client->request('GET', '/post/'.$this->oldPostId);

        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextSame('.article h2', 'Older post');
        self::assertStringContainsString("First line<br>\nSecond line", $crawler->filter('.article')->html());
        self::assertSelectorTextSame('.comment h4', 'reader');
        self::assertSame('A plain comment', $crawler->filter('.comment p')->last()->text());
    }

    public function testPostPageShowsAuthorsAboutText(): void
    {
        $this->db()->executeStatement('UPDATE user SET about_me = ? WHERE id = ?', ['I like trains', $this->userId]);

        $this->client->request('GET', '/post/'.$this->oldPostId);

        self::assertSelectorTextSame('.comment .about-me', 'I like trains');
    }

    /** @dataProvider unknownPosts */
    public function testUnknownPostIsNotFound(string $id): void
    {
        $this->client->request('GET', '/post/'.$id);

        self::assertResponseStatusCodeSame(404);
    }

    public static function unknownPosts(): array
    {
        return ['no such number' => ['999999'], 'not a number' => ['abc'], 'negative' => ['-1']];
    }

    public function testCommentNeedsLogin(): void
    {
        $this->client->request('POST', '/post/'.$this->oldPostId.'/comment', ['comment' => 'Hello']);

        self::assertResponseRedirects('/login');
        self::assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM comment'));
    }

    public function testCommentIsStoredForTheSignedInUser(): void
    {
        $this->loginAsUser();
        $this->client->request('POST', '/post/'.$this->newPostId.'/comment', ['comment' => 'Nice text']);

        self::assertResponseRedirects('/post/'.$this->newPostId);
        self::assertSame(
            [['content' => 'Nice text', 'author_id' => $this->userId]],
            $this->db()->fetchAllAssociative('SELECT content, author_id FROM comment WHERE post_id = ?', [$this->newPostId])
        );
    }

    /** @dataProvider brokenComments */
    public function testBrokenCommentIsNotStored(array $body, string $given): void
    {
        $this->loginAsUser();
        $this->client->request('POST', '/post/'.$this->newPostId.'/comment', $body);

        $this->assertServerError('Comment::setContent(): Argument #1 ($content) must be of type string, '.$given.' given');
        self::assertSame(1, (int) $this->db()->fetchOne('SELECT COUNT(*) FROM comment'));
    }

    public static function brokenComments(): array
    {
        return ['missing' => [[], 'null'], 'a list' => [['comment' => ['x']], 'array']];
    }

    public function testCommentRefusesGet(): void
    {
        $this->client->request('GET', '/post/'.$this->oldPostId.'/comment');

        self::assertResponseStatusCodeSame(405);
    }

    public function testSearchFindsByTitle(): void
    {
        $crawler = $this->client->request('GET', '/search', ['s' => 'Older']);

        self::assertResponseStatusCodeSame(200);
        self::assertSame(['Older post'], $crawler->filter('.article h2')->extract(['_text']));
        self::assertStringContainsString('Search results for "Older"', $crawler->filter('.container')->text());
    }

    public function testSearchWithoutMatch(): void
    {
        $this->client->request('GET', '/search', ['s' => 'zebra']);

        self::assertSelectorTextSame('.articles p', 'No post found.');
    }

    public function testEmptySearchListsEverything(): void
    {
        $crawler = $this->client->request('GET', '/search', ['s' => '']);

        self::assertCount(2, $crawler->filter('.article'));
    }

    /** @dataProvider brokenSearches */
    public function testBrokenSearchFails(string $url, string $given): void
    {
        $this->client->request('GET', $url);

        $this->assertServerError('PostRepository::search(): Argument #1 ($query) must be of type string, '.$given.' given');
    }

    public static function brokenSearches(): array
    {
        return ['missing' => ['/search', 'null'], 'a list' => ['/search?s[]=x', 'array']];
    }

    public function testLegalPages(): void
    {
        $this->client->request('GET', '/legal');
        self::assertSelectorExists('iframe.legal-content');

        $this->client->request('GET', '/legal/content', ['p' => 'legal.html']);
        self::assertResponseStatusCodeSame(200);
        self::assertSelectorTextSame('h2', 'Legal notice');

        $this->client->request('GET', '/legal/content', ['p' => 'missing.html']);
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/legal/content');
        self::assertResponseStatusCodeSame(404);
    }
}
