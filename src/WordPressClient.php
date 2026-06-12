<?php

declare(strict_types=1);

namespace WpDraft;

use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\RequestOptions;
use Psr\Http\Message\ResponseInterface;

final class WordPressClient
{
    public function __construct(
        private readonly ClientInterface $http,
        private readonly string $baseUrl,
        private readonly string $username,
        private readonly string $password,
        private readonly float $timeout = 10.0,
        private readonly float $connectTimeout = 5.0,
    ) {
    }

    public function createDraft(string $title, string $content): int
    {
        $url = rtrim($this->baseUrl, '/').'/wp-json/wp/v2/posts';

        try {
            $response = $this->http->request('POST', $url, [
                RequestOptions::AUTH => [$this->username, $this->password],
                RequestOptions::HEADERS => ['Accept' => 'application/json'],
                RequestOptions::JSON => [
                    'title' => $title,
                    'content' => $content,
                    'status' => 'draft',
                ],
                RequestOptions::TIMEOUT => $this->timeout,
                RequestOptions::CONNECT_TIMEOUT => $this->connectTimeout,
                RequestOptions::HTTP_ERRORS => false,
            ]);
        } catch (ConnectException $e) {
            $reason = strtolower($e->getMessage());

            if (str_contains($reason, 'timed out') || str_contains($reason, 'timeout')) {
                throw new WordPressException(sprintf('Таймаут: ответ не получен за %.0f сек.', $this->timeout));
            }

            throw new WordPressException(sprintf('Сайт недоступен: %s', $e->getMessage()));
        } catch (RequestException $e) {
            throw new WordPressException(sprintf('Ошибка запроса: %s', $e->getMessage()));
        }

        return $this->parseResponse($response, $url);
    }

    private function parseResponse(ResponseInterface $response, string $url): int
    {
        $status = $response->getStatusCode();
        $body = (string) $response->getBody();
        $payload = json_decode($body, true);

        if ($status >= 200 && $status < 300) {
            if (!is_array($payload) || !isset($payload['id']) || !is_numeric($payload['id'])) {
                throw new WordPressException(sprintf('Неожиданный ответ сервера (HTTP %d): отсутствует id', $status));
            }

            return (int) $payload['id'];
        }

        $code = is_array($payload) ? ($payload['code'] ?? null) : null;
        $message = is_array($payload) ? ($payload['message'] ?? null) : null;

        if ($status === 401 || $status === 403) {
            throw new WordPressException(sprintf(
                'Неверный логин или пароль (HTTP %d%s)%s',
                $status,
                $code ? ", $code" : '',
                $message ? ': '.$message : '.',
            ));
        }

        if ($status === 404) {
            throw new WordPressException(sprintf('REST API не найден по адресу %s (HTTP 404). Убедитесь, что это WordPress.', $url));
        }

        throw new WordPressException(sprintf(
            'Ошибка WordPress (HTTP %d%s)%s',
            $status,
            $code ? ", $code" : '',
            $message ? ': '.$message : '.',
        ));
    }
}
