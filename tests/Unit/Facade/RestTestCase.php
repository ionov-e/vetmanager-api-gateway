<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit\Facade;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use VetmanagerApiGateway\ApiConnection;
use VetmanagerApiGateway\ApiGateway;

abstract class RestTestCase extends TestCase
{
    protected ApiGateway $gateway;
    protected MockHandler $http;

    protected function setUp(): void
    {
        $this->http = new MockHandler();
        $url = 'https://clinic.test';
        $this->gateway = ApiGateway::fromFullUrlAndGuzzleClient($url, new Client([
            'base_uri' => $url,
            'headers' => ApiConnection::getHeadersForApiKey('test-key', '+03:00')->asKeyValue(),
            'handler' => HandlerStack::create($this->http),
            'http_errors' => false,
        ]));
    }

    protected function respondWith(array $data, int $status = 200): void
    {
        $this->respondWithPayload(['success' => true, 'data' => $data], $status);
    }

    protected function respondWithPayload(array $payload, int $status = 200): void
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $this->http->append(new Response($status, ['Content-Type' => 'application/json'], $body));
    }

    protected function assertNoRequestSent(): void
    {
        self::assertNull($this->http->getLastRequest(), 'No HTTP request should reach the handler');
    }

    protected function assertRequest(string $method, string $path, array $query = [], ?array $body = null): void
    {
        self::assertCount(0, $this->http, 'Expected response was not consumed');
        $request = $this->http->getLastRequest();
        self::assertNotNull($request);
        self::assertSame($method, $request->getMethod());
        self::assertSame('/rest/api/' . $path, $request->getUri()->getPath());

        parse_str($request->getUri()->getQuery(), $actualQuery);
        ksort($query);
        ksort($actualQuery);
        self::assertSame($query, $actualQuery);

        if ($body === null) {
            self::assertSame('', (string) $request->getBody());
        } else {
            self::assertSame($body, json_decode((string) $request->getBody(), true, 512, JSON_THROW_ON_ERROR));
        }
    }
}
