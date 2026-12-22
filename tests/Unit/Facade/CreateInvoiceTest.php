<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit\Facade;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use VetmanagerApiGateway\ApiConnection;
use VetmanagerApiGateway\ApiRequest;
use VetmanagerApiGateway\DTO\Invoice\CreateInvoiceResult;
use VetmanagerApiGateway\DTO\Invoice\StatusEnum;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayMalformedResponseException;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayRequestException;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayResponseException;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayUnauthorizedException;
use VetmanagerApiGateway\Facade\Invoice;

#[CoversClass(Invoice::class)]
#[CoversClass(ApiConnection::class)]
#[CoversClass(ApiRequest::class)]
#[CoversClass(CreateInvoiceResult::class)]
final class CreateInvoiceTest extends RestTestCase
{
    private const INVOICE = [
        'clinic_id' => 3,
        'client_id' => 17,
        'pet_id' => 23,
        'doctor_id' => 31,
        'amount' => 999,
        'description' => 'private-test-description',
        'goods' => [
            ['id' => '61_71_0', 'cnt' => 2, 'pr' => 130.5, 'tag_id' => 0, 'ruid' => 31, 'iddfrp' => 0],
        ],
    ];

    private const SAVED = [
        'invoice_id' => 41,
        'amount' => 130.5,
        'paid_amount' => 0,
        'status' => 'save',
        'creator_id' => 12,
        'description' => 'Saved description',
        'goods' => [['id' => '61_71_0', 'cnt' => 2, 'pr' => 130.5, 'pac' => 0, 'pa' => '']],
    ];

    #[TestWith([12])]
    #[TestWith(['12'])]
    public function testCreatesInvoiceInOnePostAndReturnsServerValues(int|string $userId): void
    {
        $this->respondWith(['invoice' => self::SAVED]);

        $result = $this->gateway->getInvoice()->createInvoice($userId, self::INVOICE);

        $data = self::INVOICE;
        $data['goods'] = '[{"id":"61_71_0","cnt":2,"pr":130.5,"tag_id":0,"ruid":31,"iddfrp":0}]';
        $this->assertRequest('POST', 'invoice/createInvoice', body: ['user_id' => 12, 'invoice_data' => $data]);
        $request = $this->http->getLastRequest();
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('test-key', $request->getHeaderLine('X-REST-API-KEY'));
        self::assertSame('+03:00', $request->getHeaderLine('X-REST-TIME-ZONE'));
        self::assertSame(41, $result->invoiceId);
        self::assertSame(130.5, $result->amount);
        self::assertSame(0.0, $result->paidAmount);
        self::assertSame(StatusEnum::Save, $result->status);
        self::assertSame(12, $result->creatorId);
        self::assertSame('Saved description', $result->description);
        self::assertSame(self::SAVED, $result->getAsArray());
    }

    public function testPreservesEncodedCombinationAndOptionalFieldsWithoutRecalculatingTotals(): void
    {
        $data = [
            'goods' => '[{"id":-5, "cnt":1.5}]',
            'discount' => '10,5',
            'increase' => 0,
            'description' => '',
        ] + self::INVOICE;
        $this->respondWith(['invoice' => ['amount' => 0] + self::SAVED]);

        $result = $this->gateway->getInvoice()->createInvoice(12, $data);

        $this->assertRequest('POST', 'invoice/createInvoice', body: ['user_id' => 12, 'invoice_data' => $data]);
        self::assertSame(0.0, $result->amount);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    #[TestWith([1.5])]
    #[TestWith(['1.5'])]
    #[TestWith(['1e2'])]
    #[TestWith([0])]
    #[TestWith([-1])]
    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith(['999999999999999999999'])]
    public function testRejectsInvalidCreatorBeforeSendingInvoice(mixed $userId): void
    {
        $this->respondWith(['invoice' => self::SAVED]);
        $this->expectException(VetmanagerApiGatewayRequestException::class);
        $this->expectExceptionMessage('createInvoice: user_id');
        try {
            $this->gateway->getInvoice()->createInvoice($userId, self::INVOICE);
        } finally {
            $this->assertNoRequestSent();
        }
    }

    #[TestWith([0])]
    #[TestWith([-1])]
    public function testConnectionRejectsNonPositiveCreatorWithoutFacade(int $userId): void
    {
        $url = 'https://clinic.test';
        $client = new Client(['base_uri' => $url, 'handler' => $this->http]);
        $connection = new ApiConnection($client, $url);
        $this->respondWith(['invoice' => self::SAVED]);

        $this->expectException(VetmanagerApiGatewayRequestException::class);
        $this->expectExceptionMessage('createInvoice: user_id');
        try {
            $connection->createInvoice($userId, self::INVOICE);
        } finally {
            $this->assertNoRequestSent();
        }
    }

    public static function invalidRequests(): iterable
    {
        yield 'missing goods' => [12, []];
        yield 'empty list' => [12, ['goods' => []]];
        yield 'single row instead of list' => [12, ['goods' => ['id' => -5, 'cnt' => 1]]];
        yield 'JSON object with numeric keys' => [12, ['goods' => '{"0":{"id":-5,"cnt":1}}']];
        yield 'empty JSON list' => [12, ['goods' => '[]']];
        yield 'broken JSON' => [12, ['goods' => '[bad']];
        yield 'non-finite quantity' => [12, ['goods' => [['id' => -5, 'cnt' => INF]]]];
        yield 'invalid UTF-8' => [12, ['description' => "\xff"] + self::INVOICE];
    }

    #[DataProvider('invalidRequests')]
    public function testInvalidRequestDoesNotReachTransport(int $userId, array $data): void
    {
        $this->expectException(VetmanagerApiGatewayRequestException::class);
        try {
            $this->gateway->getInvoice()->createInvoice($userId, $data);
        } finally {
            $this->assertNoRequestSent();
        }
    }

    #[TestWith([200])]
    #[TestWith([422])]
    #[TestWith([500])]
    public function testApiErrorReadsMessagesWithoutEchoingTheInvoice(int $status): void
    {
        $this->respondWithPayload([
            'success' => false,
            'messages' => 'Invoice line field pr is required.',
            'data' => ['invoice' => ['invoice_id' => null] + self::INVOICE],
        ], $status);

        try {
            $this->gateway->getInvoice()->createInvoice(12, self::INVOICE);
            self::fail('Expected an API error');
        } catch (VetmanagerApiGatewayResponseException $exception) {
            self::assertStringContainsString('Invoice line field pr is required.', $exception->getMessage());
            self::assertStringNotContainsString('private-test-description', $exception->getMessage());
        }
    }

    public function testAuthorizationFilterErrorKeepsExistingException(): void
    {
        $this->respondWithPayload(['success' => false, 'message' => 'Authorization failed'], 401);
        $this->expectException(VetmanagerApiGatewayUnauthorizedException::class);
        $this->expectExceptionMessage('Authorization failed');
        $this->gateway->getInvoice()->createInvoice(12, self::INVOICE);
    }

    public static function invalidResponses(): iterable
    {
        yield 'missing invoice' => [[]];
        yield 'generic CRUD list' => [['invoice' => [self::SAVED]]];
        yield 'invalid invoice' => [['invoice' => 'private-test-description']];
        yield 'missing invoice_id' => [['invoice' => ['id' => 41]]];
        yield 'null invoice_id' => [['invoice' => ['invoice_id' => null] + self::SAVED]];
        yield 'zero invoice_id' => [['invoice' => ['invoice_id' => 0] + self::SAVED]];
        yield 'invalid amount' => [['invoice' => ['amount' => 'wrong'] + self::SAVED]];
        yield 'missing paid amount' => [['invoice' => ['paid_amount' => null] + self::SAVED]];
        yield 'unknown status' => [['invoice' => ['status' => 'unexpected'] + self::SAVED]];
        yield 'invalid creator' => [['invoice' => ['creator_id' => false] + self::SAVED]];
        yield 'invalid description' => [['invoice' => ['description' => []] + self::SAVED]];
    }

    #[DataProvider('invalidResponses')]
    public function testInvalidSuccessIsNotTreatedAsACreatedInvoice(array $data): void
    {
        $this->respondWith($data);
        $this->expectException(VetmanagerApiGatewayResponseException::class);
        $this->expectExceptionMessage('data.invoice');
        $this->gateway->getInvoice()->createInvoice(12, self::INVOICE);
    }

    public function testRedirectDoesNotReplayCreationOrExposeTheBody(): void
    {
        $this->http->append(new Response(307, ['Location' => '/retry'], 'invalid-json'));
        try {
            $this->gateway->getInvoice()->createInvoice(12, self::INVOICE);
            self::fail('Expected malformed response');
        } catch (VetmanagerApiGatewayMalformedResponseException $exception) {
            self::assertSame(307, $exception->responseStatus);
            self::assertStringNotContainsString('private-test-description', $exception->getMessage());
        }
    }

    public function testTimeoutDoesNotRetryOrExposeTheInvoice(): void
    {
        $request = new Request('POST', 'https://clinic.test/rest/api/invoice/createInvoice');
        $this->http->append(new ConnectException('Request timed out', $request));
        $this->respondWith(['invoice' => self::SAVED]);

        try {
            $this->gateway->getInvoice()->createInvoice(12, self::INVOICE);
            self::fail('Expected a transport error');
        } catch (VetmanagerApiGatewayResponseException $exception) {
            self::assertCount(1, $this->http);
            self::assertStringContainsString('Request timed out', $exception->getMessage());
            self::assertStringNotContainsString('private-test-description', $exception->getMessage());
        }
    }
}
