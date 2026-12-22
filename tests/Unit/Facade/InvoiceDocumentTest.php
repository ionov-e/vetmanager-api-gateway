<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit\Facade;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use VetmanagerApiGateway\ActiveRecord\Invoice\InvoiceOnly;
use VetmanagerApiGateway\ActiveRecord\InvoiceDocument\InvoiceDocumentOnly;
use VetmanagerApiGateway\ActiveRecord\InvoiceDocument\InvoiceDocumentPlusGoodSaleParamAndUnitAndInvoiceAndGood;
use VetmanagerApiGateway\ActiveRecord\InvoiceDocument\InvoiceDocumentPlusGoodSaleParamAndUnitAndInvoiceAndGoodWithPartyInfoAndMinMax;
use VetmanagerApiGateway\DTO\InvoiceDocument\InvoiceDocumentOnlyDto;
use VetmanagerApiGateway\DtoFactory;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayResponseException;
use VetmanagerApiGateway\Facade\InvoiceDocument;

#[CoversClass(InvoiceDocument::class)]
final class InvoiceDocumentTest extends RestTestCase
{
    private const PRICE_DETAILS = [
        'party_info' => [['id' => 91]],
        'min_price' => 110.25,
        'max_price' => 140.75,
        'min_price_percent' => 12.5,
        'max_price_percent' => 15.5,
    ];

    public function testGetByIdIncludesPriceLimitsAndRelatedModelsInOneRequest(): void
    {
        $this->respondWith(['invoiceDocument' => InvoiceFixtures::DOCUMENT_LIST_ITEM + self::PRICE_DETAILS]);

        $document = $this->gateway->getInvoiceDocument()->getById(51);

        self::assertInstanceOf(InvoiceDocumentPlusGoodSaleParamAndUnitAndInvoiceAndGoodWithPartyInfoAndMinMax::class, $document);
        self::assertSame(51, $document->getId());
        self::assertSame(41, $document->getInvoiceId());
        self::assertSame(61, $document->getGoodId());
        self::assertSame(71, $document->getSaleParamId());
        self::assertSame(2.0, $document->getQuantity());
        self::assertSame(125.25, $document->getPrice());
        self::assertSame(110.25, $document->getMinPrice());
        self::assertSame(140.75, $document->getMaxPrice());
        self::assertSame(12.5, $document->getMinPriceInPercents());
        self::assertSame(15.5, $document->getMaxPriceInPercents());
        self::assertSame([['id' => 91]], $document->getPartyInfo());
        self::assertInstanceOf(InvoiceOnly::class, $document->getInvoice());
        self::assertSame(41, $document->getInvoice()->getId());
        self::assertSame(61, $document->getGood()->getId());
        self::assertSame(71, $document->getGoodSaleParam()->getId());
        $this->assertRequest('GET', 'invoiceDocument/51');
    }

    #[TestWith([125.25, 1.5])]
    #[TestWith(['125.25', '1.5'])]
    #[TestWith([0, 2])]
    #[TestWith([0.0, 2.0])]
    #[TestWith(['0', '2'])]
    public function testPricesAndQuantitiesInListAndDetail(int|float|string $price, int|float|string $quantity): void
    {
        $row = [
            'price' => $price,
            'quantity' => $quantity,
            'document' => ['paid_amount' => 0, 'discount' => '0'] + InvoiceFixtures::INVOICE,
        ] + InvoiceFixtures::DOCUMENT_LIST_ITEM;
        $this->respondWith(['invoiceDocument' => [$row], 'totalCount' => 1]);
        $this->respondWith(['invoiceDocument' => $row + self::PRICE_DETAILS]);

        $facade = $this->gateway->getInvoiceDocument();
        foreach ([$facade->getAll(1)[0], $facade->getById(51)] as $item) {
            self::assertSame((float)$price, $item->getPrice());
            self::assertSame((float)$quantity, $item->getQuantity());
            self::assertSame(0.0, $item->getInvoice()->getPaidAmount());
            self::assertSame(0.0, $item->getInvoice()->getDiscount());
        }
    }

    #[TestWith([0, 0, 0, 0])]
    #[TestWith([100, 150, 5, 10])]
    public function testIntegerPriceLimits(int $min, int $max, int $minPercent, int $maxPercent): void
    {
        $this->respondWith(['invoiceDocument' => [
            'min_price' => $min,
            'max_price' => $max,
            'min_price_percent' => $minPercent,
            'max_price_percent' => $maxPercent,
        ] + InvoiceFixtures::DOCUMENT_LIST_ITEM + self::PRICE_DETAILS]);

        $item = $this->gateway->getInvoiceDocument()->getById(51);
        self::assertSame((float)$min, $item->getMinPrice());
        self::assertSame((float)$max, $item->getMaxPrice());
        self::assertSame((float)$minPercent, $item->getMinPriceInPercents());
        self::assertSame((float)$maxPercent, $item->getMaxPriceInPercents());
    }

    public function testNullPriceIsNotZero(): void
    {
        $row = ['price' => null] + InvoiceFixtures::DOCUMENT_LIST_ITEM;
        $dto = DtoFactory::withDefaultSerializer()->getFromSingleModelAsArray($row, InvoiceDocumentOnlyDto::class);
        self::assertNull($dto->getPrice());

        $this->respondWith(['invoiceDocument' => $row + self::PRICE_DETAILS]);
        $item = $this->gateway->getInvoiceDocument()->getById(51);
        $this->expectException(VetmanagerApiGatewayResponseException::class);
        $this->expectExceptionMessage('price');
        $item->getPrice();
    }

    public function testInvalidPriceStringIsRejected(): void
    {
        $this->respondWith(['invoiceDocument' => ['price' => 'invalid'] + InvoiceFixtures::DOCUMENT_LIST_ITEM + self::PRICE_DETAILS]);
        $item = $this->gateway->getInvoiceDocument()->getById(51);
        $this->expectException(VetmanagerApiGatewayResponseException::class);
        $item->getPrice();
    }

    public function testGetAllLoadsPriceLimitsOnlyWhenRequestedForOneOfTheDocuments(): void
    {
        $second = ['id' => '52'] + InvoiceFixtures::DOCUMENT_LIST_ITEM;
        $this->respondWith(['invoiceDocument' => [InvoiceFixtures::DOCUMENT_LIST_ITEM, $second], 'totalCount' => 2]);

        $documents = $this->gateway->getInvoiceDocument()->getAll(5);

        self::assertCount(2, $documents);
        self::assertInstanceOf(InvoiceDocumentPlusGoodSaleParamAndUnitAndInvoiceAndGood::class, $documents[0]);
        self::assertSame(51, $documents[0]->getId());
        self::assertSame(52, $documents[1]->getId());
        self::assertSame(41, $documents[1]->getInvoice()->getId());
        self::assertSame(61, $documents[1]->getGood()->getId());
        self::assertSame(71, $documents[1]->getGoodSaleParam()->getId());
        $this->assertRequest('GET', 'invoiceDocument', [
            'limit' => '5', 'offset' => '0', 'sort' => '[{"property":"id","direction":"ASC"}]',
        ]);

        $this->respondWith(['invoiceDocument' => $second + self::PRICE_DETAILS]);
        self::assertSame(110.25, $documents[1]->getMinPrice());
        $this->assertRequest('GET', 'invoiceDocument/52');
    }

    public function testRestoredDocumentFetchesItsInvoiceByDocumentId(): void
    {
        $document = $this->gateway->getInvoiceDocument()->fromSingleModelAsArray(InvoiceFixtures::DOCUMENT);
        self::assertInstanceOf(InvoiceDocumentOnly::class, $document);
        self::assertSame(51, $document->getId());
        self::assertSame(125.25, $document->getPrice());
        $this->respondWith(['invoice' => InvoiceFixtures::INVOICE_LIST_ITEM + ['invoiceDocuments' => []]]);

        self::assertSame(41, $document->getInvoice()->getId());
        $this->assertRequest('GET', 'invoice/41');
    }
}
