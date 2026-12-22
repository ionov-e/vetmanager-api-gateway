<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit\Facade;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use VetmanagerApiGateway\ActiveRecord\Invoice\AbstractInvoice;
use VetmanagerApiGateway\ActiveRecord\InvoiceDocument\AbstractInvoiceDocument;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayInvoiceWriteException;
use VetmanagerApiGateway\Facade\Invoice;
use VetmanagerApiGateway\Facade\InvoiceDocument;

#[CoversClass(Invoice::class)]
#[CoversClass(InvoiceDocument::class)]
#[CoversClass(AbstractInvoice::class)]
#[CoversClass(AbstractInvoiceDocument::class)]
#[CoversClass(VetmanagerApiGatewayInvoiceWriteException::class)]
final class InvoiceWriteTest extends RestTestCase
{
    public static function writes(): iterable
    {
        foreach (['invoice', 'invoiceDocument'] as $resource) {
            foreach (['POST', 'PUT', 'DELETE'] as $method) {
                yield "$method $resource" => [$resource, $method];
            }
        }
    }

    #[DataProvider('writes')]
    public function testFacadeRejectsDirectWrites(string $resource, string $method): void
    {
        $facade = $resource === 'invoice' ? $this->gateway->getInvoice() : $this->gateway->getInvoiceDocument();
        $data = ['description' => 'private-test-value'];

        $this->assertWriteRejected($resource, $method, fn () => match ($method) {
            'POST' => $facade->createNewUsingArray($data),
            'PUT' => $facade->updateUsingIdAndArray(41, $data),
            'DELETE' => $facade->delete(41),
        });
    }

    #[DataProvider('writes')]
    public function testActiveRecordRejectsDirectWrites(string $resource, string $method): void
    {
        $record = $resource === 'invoice'
            ? $this->gateway->getInvoice()->fromSingleModelAsArray(InvoiceFixtures::INVOICE)
            : $this->gateway->getInvoiceDocument()->fromSingleModelAsArray(InvoiceFixtures::DOCUMENT);

        $this->assertRecordWriteRejected($record, $resource, $method);
    }

    #[DataProvider('writes')]
    public function testLocalSettersStillWorkAndWriteIsRejectedEvenWithoutAnId(string $resource, string $method): void
    {
        if ($resource === 'invoice') {
            $record = $this->gateway->getInvoice()->getNewEmpty()->setAmount(250.5);
            self::assertSame(250.5, $record->getAmount());
        } else {
            $record = $this->gateway->getInvoiceDocument()->getNewEmpty()->setPrice(125.25);
            self::assertSame(125.25, $record->getPrice());
        }

        $this->assertRecordWriteRejected($record, $resource, $method);
    }

    private function assertRecordWriteRejected(
        AbstractInvoice|AbstractInvoiceDocument $record,
        string $resource,
        string $method
    ): void {
        $this->assertWriteRejected($resource, $method, fn () => match ($method) {
            'POST' => $record->create(),
            'PUT' => $record->update(),
            'DELETE' => $record->delete(),
        });
    }

    private function assertWriteRejected(string $resource, string $method, callable $write): void
    {
        $this->respondWith([]);
        try {
            $write();
            self::fail("Expected $method $resource to be rejected");
        } catch (VetmanagerApiGatewayInvoiceWriteException $exception) {
            self::assertSame($method, $exception->method);
            self::assertSame($resource, $exception->resource);
            self::assertStringContainsString("$method /rest/api/$resource", $exception->getMessage());
            self::assertStringNotContainsString('private-test-value', $exception->getMessage());
            if ($method === 'POST') {
                self::assertStringContainsString('createInvoice', $exception->getMessage());
            }
        } finally {
            $this->assertNoRequestSent();
        }
    }
}
