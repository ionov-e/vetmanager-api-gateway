<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use VetmanagerApiGateway\ApiRequest;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayMalformedResponseException;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayResponseException;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayUnauthorizedException;

#[CoversClass(ApiRequest::class)]
#[CoversClass(VetmanagerApiGatewayMalformedResponseException::class)]
class ApiRequestTest extends TestCase
{
    public static function malformedResponseProvider(): array
    {
        return [
            'empty body' => [
                '',
                VetmanagerApiGatewayMalformedResponseException::REASON_INVALID_JSON,
                'not_decoded',
                true,
            ],
            'JSON null' => [
                'null',
                VetmanagerApiGatewayMalformedResponseException::REASON_UNEXPECTED_DECODED_TYPE,
                'null',
                false,
            ],
            'invalid JSON' => [
                '<html>patient-secret</html>',
                VetmanagerApiGatewayMalformedResponseException::REASON_INVALID_JSON,
                'not_decoded',
                true,
            ],
            'JSON string' => [
                '"patient-secret"',
                VetmanagerApiGatewayMalformedResponseException::REASON_UNEXPECTED_DECODED_TYPE,
                'string',
                false,
            ],
            'JSON integer' => [
                '42',
                VetmanagerApiGatewayMalformedResponseException::REASON_UNEXPECTED_DECODED_TYPE,
                'int',
                false,
            ],
            'JSON boolean' => [
                'true',
                VetmanagerApiGatewayMalformedResponseException::REASON_UNEXPECTED_DECODED_TYPE,
                'bool',
                false,
            ],
            'JSON list' => [
                '[]',
                VetmanagerApiGatewayMalformedResponseException::REASON_MISSING_SUCCESS,
                'array',
                false,
            ],
            'JSON object without success' => [
                '{"data":[]}',
                VetmanagerApiGatewayMalformedResponseException::REASON_MISSING_SUCCESS,
                'array',
                false,
            ],
        ];
    }

    #[DataProvider('malformedResponseProvider')]
    public function testMalformedSuccessfulResponseThrowsDiagnosticException(
        string $body,
        string $expectedReason,
        string $expectedDecodedType,
        bool $expectsJsonError,
    ): void {
        $request = $this->makeRequest(new Response(200, ['Content-Type' => 'application/json'], $body));

        try {
            $request->getResponseAsArray();
            self::fail('Malformed response must throw an exception');
        } catch (VetmanagerApiGatewayMalformedResponseException $exception) {
            self::assertSame(200, $exception->responseStatus);
            self::assertSame('application/json', $exception->contentType);
            self::assertSame(strlen($body), $exception->bodyLength);
            self::assertSame(hash('sha256', $body), $exception->bodyHash);
            self::assertSame($expectedReason, $exception->reason);
            self::assertSame($expectedDecodedType, $exception->decodedType);
            self::assertSame($expectsJsonError, !is_null($exception->jsonError));
            self::assertStringNotContainsString('patient-secret', $exception->getMessage());
        }
    }

    public function testSuccessfulResponsesRemainUnchanged(): void
    {
        foreach ([200, 201] as $status) {
            $payload = ['success' => true, 'data' => ['clients' => []]];
            $request = $this->makeRequest(new Response($status, [], json_encode($payload, JSON_THROW_ON_ERROR)));

            self::assertSame($payload, $request->getResponseAsArray());
        }
    }

    public function testSuccessfulErrorResponseKeepsExistingException(): void
    {
        $request = $this->makeRequest(new Response(200, [], json_encode([
            'success' => false,
            'message' => 'Expected API error',
        ], JSON_THROW_ON_ERROR)));

        $this->expectException(VetmanagerApiGatewayResponseException::class);
        $this->expectExceptionMessage('Expected API error');

        $request->getResponseAsArray();
    }

    public function testValidUnauthorizedResponseKeepsExistingException(): void
    {
        $request = $this->makeRequest(new Response(401, [], json_encode([
            'success' => false,
            'message' => 'Authorization failed',
        ], JSON_THROW_ON_ERROR)));

        $this->expectException(VetmanagerApiGatewayUnauthorizedException::class);
        $this->expectExceptionMessage('Authorization failed');

        $request->getResponseAsArray();
    }

    public function testValidNonSuccessfulHttpResponseKeepsExistingException(): void
    {
        $request = $this->makeRequest(new Response(503, [], json_encode([
            'message' => 'Service unavailable',
        ], JSON_THROW_ON_ERROR)));

        $this->expectException(VetmanagerApiGatewayResponseException::class);
        $this->expectExceptionMessage('Service unavailable');

        $request->getResponseAsArray();
    }

    public function testMalformedNonSuccessfulHttpResponseUsesDiagnosticException(): void
    {
        $body = '<html>proxy error</html>';
        $request = $this->makeRequest(new Response(503, ['Content-Type' => 'text/html'], $body));

        try {
            $request->getResponseAsArray();
            self::fail('Malformed response must throw an exception');
        } catch (VetmanagerApiGatewayMalformedResponseException $exception) {
            self::assertSame(503, $exception->responseStatus);
            self::assertSame('text/html', $exception->contentType);
            self::assertSame(VetmanagerApiGatewayMalformedResponseException::REASON_INVALID_JSON, $exception->reason);
            self::assertStringNotContainsString($body, $exception->getMessage());
        }
    }

    private function makeRequest(Response $response): ApiRequest
    {
        $handler = HandlerStack::create(new MockHandler([$response]));
        $client = new Client([
            'base_uri' => 'https://clinic.example',
            'handler' => $handler,
            'http_errors' => false,
        ]);

        return new ApiRequest($client, 'https://clinic.example', 'GET', '/rest/api/client');
    }
}
