<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit\Facade;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use VetmanagerApiGateway\ApiConnection;
use VetmanagerApiGateway\ApiRequest;
use VetmanagerApiGateway\DTO\Invoice\PayInvoiceResult;
use VetmanagerApiGateway\DTO\Invoice\PaymentStatusEnum;
use VetmanagerApiGateway\DTO\Invoice\StatusEnum;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayMalformedResponseException;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayRequestException;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayResponseException;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayUnauthorizedException;
use VetmanagerApiGateway\Facade\Invoice;

#[CoversClass(Invoice::class)]
#[CoversClass(ApiConnection::class)]
#[CoversClass(ApiRequest::class)]
#[CoversClass(PayInvoiceResult::class)]
final class PayInvoiceTest extends RestTestCase
{
    private const PAID = [
        'invoice_id' => 41,
        'status' => 'exec',
        'amount' => '200.0000000000',
        'paid_amount' => '200.0000000000',
        'payment_status' => 'full',
    ];

    public static function payments(): iterable
    {
        yield 'debt' => [0, '0.0000000000', PaymentStatusEnum::None];
        yield 'partial including previous payments' => ['40,50', '80.50', PaymentStatusEnum::Partial];
        yield 'final payment' => [119.5, '200.0000000000', PaymentStatusEnum::Full];
        yield 'from balance' => [0, 200, PaymentStatusEnum::Full];
        yield 'excess funds' => [250, 200, PaymentStatusEnum::Full];
    }

    #[DataProvider('payments')]
    public function testPayInvoiceReturnsServerTotalsAndPaymentStatus(
        int|float|string $received,
        int|string $paid,
        PaymentStatusEnum $expectedStatus
    ): void {
        $invoice = ['paid_amount' => $paid, 'payment_status' => $expectedStatus->value] + self::PAID;
        $this->respondWith(['invoice' => $invoice], 201);

        $result = $this->gateway->getInvoice()->payInvoice(
            userId: 12,
            clinicId: 3,
            clientId: 17,
            invoiceId: 41,
            amount: $received
        );

        $this->assertRequest('POST', 'invoice/payInvoice', body: [
            'user_id' => 12,
            'clinic_id' => 3,
            'invoice_data' => ['client_id' => 17, 'invoice_id' => 41, 'amount' => $received],
        ]);
        $request = $this->http->getLastRequest();
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('test-key', $request->getHeaderLine('X-REST-API-KEY'));
        self::assertSame(41, $result->invoiceId);
        self::assertSame(StatusEnum::Exec, $result->status);
        self::assertSame(200.0, $result->amount);
        self::assertSame((float)$paid, $result->paidAmount);
        self::assertSame($expectedStatus, $result->paymentStatus);
        self::assertSame($invoice, $result->getAsArray());
    }

    public function testAcceptsMatchingStringIdAndZeroTotal(): void
    {
        $this->respondWith(['invoice' => [
            'invoice_id' => '41', 'amount' => 0, 'paid_amount' => '0',
        ] + self::PAID]);

        $result = $this->gateway->getInvoice()->payInvoice('12', '3', '17', '41', 0);

        $this->assertRequest('POST', 'invoice/payInvoice', body: [
            'user_id' => 12,
            'clinic_id' => 3,
            'invoice_data' => ['client_id' => 17, 'invoice_id' => 41, 'amount' => 0],
        ]);
        self::assertSame(41, $result->invoiceId);
        self::assertSame(0.0, $result->amount);
        self::assertSame(0.0, $result->paidAmount);
    }

    public static function invalidPayments(): iterable
    {
        yield 'user' => [0, 3, 17, 41, 10];
        yield 'clinic' => [12, -1, 17, 41, 10];
        yield 'client' => [12, 3, 0, 41, 10];
        yield 'invoice' => [12, 3, 17, 0, 10];
        yield 'boolean actor' => [true, 3, 17, 41, 10];
        yield 'fractional clinic' => [12, '3.5', 17, 41, 10];
        yield 'fractional client' => [12, 3, 17.5, 41, 10];
        yield 'scientific invoice id' => [12, 3, 17, '1e2', 10];
        yield 'fractional invoice id' => [12, 3, 17, '1.5', 10];
        yield 'boolean amount' => [12, 3, 17, 41, false];
        yield 'missing amount' => [12, 3, 17, 41, null];
        foreach ([-1, '-0,01', '', 'oops', INF, NAN, '1e100', '1e15', '999999999999999.99'] as $amount) {
            yield "amount '$amount'" => [12, 3, 17, 41, $amount];
        }
    }

    #[DataProvider('invalidPayments')]
    public function testInvalidPaymentDoesNotReachTransport(
        mixed $userId,
        mixed $clinicId,
        mixed $clientId,
        mixed $invoiceId,
        mixed $amount
    ): void {
        $this->expectException(VetmanagerApiGatewayRequestException::class);
        try {
            $this->gateway->getInvoice()->payInvoice($userId, $clinicId, $clientId, $invoiceId, $amount);
        } finally {
            $this->assertNoRequestSent();
        }
    }

    public static function malformedPayments(): iterable
    {
        yield 'missing invoice' => [[]];
        yield 'generic CRUD list' => [['invoice' => [self::PAID]]];
        yield 'missing id' => [['invoice' => ['id' => 41]]];
        foreach ([
            'invoice_id' => [42, '41.5', true],
            'status' => ['save', null],
            'payment_status' => ['paid', [], null],
            'amount' => [null, '1e400'],
            'paid_amount' => [false, 'invalid', null],
        ] as $field => $values) {
            foreach ($values as $index => $value) {
                yield "$field #$index" => [['invoice' => [$field => $value] + self::PAID]];
            }
        }
    }

    #[DataProvider('malformedPayments')]
    public function testRejectsIncompleteOrMismatchedSuccess(array $data): void
    {
        $this->respondWith($data);
        $this->expectException(VetmanagerApiGatewayResponseException::class);
        $this->expectExceptionMessage('data.invoice');
        $this->gateway->getInvoice()->payInvoice(12, 3, 17, 41, 20);
    }

    #[TestWith([200, ['messages' => 'Payment refused'], 'Payment refused'])]
    #[TestWith([403, ['message' => 'Access denied'], 'Access denied'])]
    #[TestWith([404, ['messages' => 'No matching invoice'], 'No matching invoice'])]
    #[TestWith([409, ['messages' => 'Already paid'], 'Already paid'])]
    #[TestWith([409, ['messages' => 'Payment in progress'], 'Payment in progress'])]
    #[TestWith([422, ['messages' => '', 'error_data' => ['message' => 'No cassa']], 'No cassa'])]
    #[TestWith([500, ['messages' => 'Server error'], 'Server error'])]
    #[TestWith([500, [], '---Не было сообщения---'])]
    #[TestWith([200, ['message' => ' ', 'messages' => [], 'error_data' => ['message' => null]], '---Не было сообщения---'])]
    #[TestWith([422, ['message' => 'First', 'messages' => 'Second', 'error_data' => ['message' => 'Third']], 'First'])]
    public function testPaymentErrorDoesNotRepeatOrExposePayload(int $status, array $error, string $message): void
    {
        $this->respondWithPayload($error + [
            'success' => false,
            'data' => ['invoice' => ['amount' => 123.45]],
        ], $status);
        $this->respondWith(['invoice' => self::PAID]);

        try {
            $this->gateway->getInvoice()->payInvoice(12, 3, 17, 41, 123.45);
            self::fail('Expected payment error');
        } catch (VetmanagerApiGatewayResponseException $exception) {
            self::assertCount(1, $this->http);
            self::assertStringContainsString($message, $exception->getMessage());
            self::assertStringNotContainsString('123.45', $exception->getMessage());
        }
    }

    public function testUnauthorizedPaymentKeepsExistingException(): void
    {
        $this->respondWithPayload(['success' => false, 'message' => 'Authorization failed'], 401);
        $this->expectException(VetmanagerApiGatewayUnauthorizedException::class);
        $this->gateway->getInvoice()->payInvoice(12, 3, 17, 41, 20);
    }

    public function testTimeoutDoesNotReplayPayment(): void
    {
        $request = new Request('POST', 'https://clinic.test/rest/api/invoice/payInvoice');
        $this->http->append(new ConnectException('Request timed out', $request));
        $this->respondWith(['invoice' => self::PAID]);

        $this->expectException(VetmanagerApiGatewayResponseException::class);
        $this->expectExceptionMessage('Request timed out');
        try {
            $this->gateway->getInvoice()->payInvoice(12, 3, 17, 41, 20);
        } finally {
            self::assertCount(1, $this->http);
        }
    }

    public function testRedirectDoesNotReplayPayment(): void
    {
        $this->http->append(new Response(307, ['Location' => '/retry']));
        $this->respondWith(['invoice' => self::PAID]);

        $this->expectException(VetmanagerApiGatewayMalformedResponseException::class);
        try {
            $this->gateway->getInvoice()->payInvoice(12, 3, 17, 41, 20);
        } finally {
            self::assertCount(1, $this->http);
        }
    }
}
