<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit\Facade;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use VetmanagerApiGateway\ActiveRecord\Invoice\InvoiceOnly;
use VetmanagerApiGateway\ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctor;
use VetmanagerApiGateway\ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctorAndDocuments;
use VetmanagerApiGateway\ActiveRecord\InvoiceDocument\InvoiceDocumentOnly;
use VetmanagerApiGateway\DTO\Invoice\InvoiceOnlyDto;
use VetmanagerApiGateway\DTO\Invoice\PaymentStatusEnum;
use VetmanagerApiGateway\DTO\Invoice\StatusEnum;
use VetmanagerApiGateway\DtoFactory;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayResponseException;
use VetmanagerApiGateway\Facade\Invoice;

#[CoversClass(Invoice::class)]
final class InvoiceTest extends RestTestCase
{
    public function testGetByIdIncludesRelatedModelsAndDocumentsInOneRequest(): void
    {
        $this->respondWith(['invoice' => InvoiceFixtures::INVOICE_LIST_ITEM + [
            'discount' => '5.25',
            'invoiceDocuments' => [InvoiceFixtures::DOCUMENT],
        ]]);

        $invoice = $this->gateway->getInvoice()->getById(41);

        self::assertInstanceOf(InvoicePlusClientAndPetAndDoctorAndDocuments::class, $invoice);
        self::assertSame(41, $invoice->getId());
        self::assertSame(StatusEnum::Exec, $invoice->getStatusAsEnum());
        self::assertSame(PaymentStatusEnum::Partial, $invoice->getPaymentStatusAsEnum());
        self::assertSame(250.5, $invoice->getAmount());
        self::assertSame(100.0, $invoice->getPaidAmount());
        self::assertSame(5.25, $invoice->getDiscount());
        self::assertSame(17, $invoice->getClient()->getId());
        self::assertSame(23, $invoice->getPet()->getId());
        self::assertSame(3, $invoice->getPetType()->getId());
        self::assertSame(31, $invoice->getUser()->getId());

        $documents = $invoice->getInvoiceDocuments();
        self::assertCount(1, $documents);
        self::assertInstanceOf(InvoiceDocumentOnly::class, $documents[0]);
        self::assertSame(51, $documents[0]->getId());
        self::assertSame(41, $documents[0]->getInvoiceId());
        self::assertSame(125.25, $documents[0]->getPrice());
        $this->assertRequest('GET', 'invoice/41');
    }

    #[TestWith([0, 0.0])]
    #[TestWith([0.0, 0.0])]
    #[TestWith(['0', 0.0])]
    #[TestWith(['0.00', 0.0])]
    #[TestWith([12.5, 12.5])]
    #[TestWith(['12.50', 12.5])]
    public function testInvoiceNumbersInListAndDetail(int|float|string $value, float $expected): void
    {
        $row = ['paid_amount' => $value, 'discount' => $value] + InvoiceFixtures::INVOICE_LIST_ITEM;
        $this->respondWith(['invoice' => [$row], 'totalCount' => 1]);
        $this->respondWith(['invoice' => $row + [
            'invoiceDocuments' => [['price' => $value, 'quantity' => 1.5] + InvoiceFixtures::DOCUMENT],
        ]]);

        $invoice = $this->gateway->getInvoice()->getAll(1)[0];
        self::assertSame($expected, $invoice->getPaidAmount());
        self::assertSame($expected, $invoice->getDiscount());

        $detail = $this->gateway->getInvoice()->getById(41);
        self::assertSame($expected, $detail->getPaidAmount());
        self::assertSame($expected, $detail->getDiscount());
        $item = $detail->getInvoiceDocuments()[0];
        self::assertSame($expected, $item->getPrice());
        self::assertSame(1.5, $item->getQuantity());
    }

    #[TestWith(['paid_amount', 'getPaidAmount'])]
    #[TestWith(['discount', 'getDiscount'])]
    public function testNullIsNotAZeroAmount(string $field, string $getter): void
    {
        $row = [$field => null] + InvoiceFixtures::INVOICE_LIST_ITEM;
        $dto = DtoFactory::withDefaultSerializer()->getFromSingleModelAsArray($row, InvoiceOnlyDto::class);
        self::assertNull($dto->$getter());

        $this->respondWith(['invoice' => [$row], 'totalCount' => 1]);
        $invoice = $this->gateway->getInvoice()->getAll(1)[0];
        $this->expectException(VetmanagerApiGatewayResponseException::class);
        $this->expectExceptionMessage($field);
        $invoice->$getter();
    }

    public function testGetAllLoadsDocumentsOnlyWhenRequestedForOneOfTheInvoices(): void
    {
        $second = ['id' => '42'] + InvoiceFixtures::INVOICE_LIST_ITEM;
        $this->respondWith(['invoice' => [InvoiceFixtures::INVOICE_LIST_ITEM, $second], 'totalCount' => 3]);

        $invoices = $this->gateway->getInvoice()->getAll(2);

        self::assertCount(2, $invoices);
        self::assertInstanceOf(InvoicePlusClientAndPetAndDoctor::class, $invoices[0]);
        self::assertSame(41, $invoices[0]->getId());
        self::assertSame(42, $invoices[1]->getId());
        self::assertSame(17, $invoices[1]->getClient()->getId());
        self::assertSame(23, $invoices[1]->getPet()->getId());
        self::assertSame(31, $invoices[1]->getUser()->getId());
        $this->assertRequest('GET', 'invoice', [
            'limit' => '2', 'offset' => '0', 'sort' => '[{"property":"id","direction":"ASC"}]',
        ]);

        $this->respondWith(['invoice' => $second + ['invoiceDocuments' => []]]);
        self::assertSame([], $invoices[1]->getInvoiceDocuments());
        $this->assertRequest('GET', 'invoice/42');
    }

    public function testRestoredInvoiceLoadsPaymentsByInvoiceId(): void
    {
        $invoice = $this->gateway->getInvoice()->fromSingleModelAsArray(InvoiceFixtures::INVOICE);
        self::assertInstanceOf(InvoiceOnly::class, $invoice);
        $this->respondWith(['payment' => [['id' => '81', 'invoice_id' => '41', 'amount' => '100.00']]]);

        $payments = $invoice->getPayments();

        self::assertCount(1, $payments);
        self::assertSame(81, $payments[0]->getId());
        self::assertSame(41, $payments[0]->getInvoiceId());
        self::assertSame(100.0, $payments[0]->getAmount());
        $this->assertRequest('GET', 'payment', ['invoice_id' => '41']);
    }
}
