<?php

declare(strict_types=1);

namespace WpDraft\Tests;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use WpDraft\WordPressClient;
use WpDraft\WordPressException;

final class WordPressClientTest extends TestCase
{
    /** @var array<int, array<string, mixed>> */
    private array $sent = [];

    private function client(MockHandler $mock): WordPressClient
    {
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::history($this->sent));

        return new WordPressClient(
            new Client(['handler' => $stack]),
            'https://blog.example.com',
            'admin',
            'app-pass',
        );
    }

    public function test_returns_post_id_on_success(): void
    {
        $client = $this->client(new MockHandler([
            new Response(201, [], json_encode(['id' => 42, 'status' => 'draft'])),
        ]));

        self::assertSame(42, $client->createDraft('Заголовок', 'Тело'));

        $request = $this->sent[0]['request'];
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://blog.example.com/wp-json/wp/v2/posts', (string) $request->getUri());
        self::assertSame('Basic '.base64_encode('admin:app-pass'), $request->getHeaderLine('Authorization'));

        $body = json_decode((string) $request->getBody(), true);
        self::assertSame('draft', $body['status']);
        self::assertSame('Заголовок', $body['title']);
    }

    public function test_throws_on_invalid_credentials(): void
    {
        $client = $this->client(new MockHandler([
            new Response(401, [], json_encode(['code' => 'rest_cannot_create', 'message' => 'Forbidden'])),
        ]));

        $this->expectException(WordPressException::class);
        $this->expectExceptionMessage('Неверный логин или пароль');

        $client->createDraft('t', 'c');
    }

    public function test_throws_on_missing_rest_api(): void
    {
        $client = $this->client(new MockHandler([new Response(404)]));

        $this->expectException(WordPressException::class);
        $this->expectExceptionMessage('REST API не найден');

        $client->createDraft('t', 'c');
    }

    public function test_throws_on_timeout(): void
    {
        $client = $this->client(new MockHandler([
            new ConnectException('cURL error 28: Operation timed out', new Request('POST', '/')),
        ]));

        $this->expectException(WordPressException::class);
        $this->expectExceptionMessage('Таймаут');

        $client->createDraft('t', 'c');
    }

    public function test_throws_when_host_unreachable(): void
    {
        $client = $this->client(new MockHandler([
            new ConnectException('cURL error 6: Could not resolve host', new Request('POST', '/')),
        ]));

        $this->expectException(WordPressException::class);
        $this->expectExceptionMessage('Сайт недоступен');

        $client->createDraft('t', 'c');
    }
}
