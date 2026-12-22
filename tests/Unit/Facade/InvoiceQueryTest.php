<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit\Facade;

use Otis22\VetmanagerRestApi\Query\Builder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use VetmanagerApiGateway\ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctor;
use VetmanagerApiGateway\ActiveRecord\InvoiceDocument\InvoiceDocumentPlusGoodSaleParamAndUnitAndInvoiceAndGood;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayResponseException;
use VetmanagerApiGateway\Facade\Invoice;
use VetmanagerApiGateway\Facade\InvoiceDocument;

#[CoversClass(Invoice::class)]
#[CoversClass(InvoiceDocument::class)]
final class InvoiceQueryTest extends RestTestCase
{
    private function facade(string $resource): Invoice|InvoiceDocument
    {
        return match ($resource) {
            'invoice' => $this->gateway->getInvoice(),
            'invoiceDocument' => $this->gateway->getInvoiceDocument(),
        };
    }

    public static function resources(): iterable
    {
        yield 'invoice' => [
            'invoice',
            'client_id',
            InvoiceFixtures::INVOICE_LIST_ITEM,
            InvoicePlusClientAndPetAndDoctor::class,
        ];
        yield 'invoiceDocument' => [
            'invoiceDocument',
            'document_id',
            InvoiceFixtures::DOCUMENT_LIST_ITEM,
            InvoiceDocumentPlusGoodSaleParamAndUnitAndInvoiceAndGood::class,
        ];
    }

    #[DataProvider('resources')]
    public function testQueryBuilderAppliesFilterSortAndPage(
        string $resource,
        string $field,
        array $row,
        string $recordClass
    ): void {
        $this->respondWith([$resource => [$row], 'totalCount' => 11]);
        $builder = (new Builder())->where($field, $row[$field])->orderBy('id', 'desc');

        $records = $this->facade($resource)->getByQueryBuilder($builder, 5, 2);

        self::assertCount(1, $records);
        self::assertInstanceOf($recordClass, $records[0]);
        self::assertSame((int) $row['id'], $records[0]->getId());
        $this->assertRequest('GET', $resource, [
            'filter' => json_encode([['property' => $field, 'value' => $row[$field]]], JSON_THROW_ON_ERROR),
            'sort' => '[{"property":"id","direction":"DESC"}]',
            'limit' => '5',
            'offset' => '10',
        ]);
    }

    #[DataProvider('resources')]
    public function testNextPageKeepsFilterAndAdvancesOffset(
        string $resource,
        string $field,
        array $row,
        string $recordClass
    ): void {
        $facade = $this->facade($resource);
        $page = (new Builder())->where($field, $row[$field])->paginate(1, 0);
        $query = [
            'filter' => json_encode([['property' => $field, 'value' => $row[$field]]], JSON_THROW_ON_ERROR),
            'sort' => '[{"property":"id","direction":"ASC"}]',
            'limit' => '1',
        ];

        $this->respondWith([$resource => [$row], 'totalCount' => 2]);
        $first = $facade->getByPagedQuery($page);
        self::assertCount(1, $first);
        self::assertInstanceOf($recordClass, $first[0]);
        self::assertSame((int) $row['id'], $first[0]->getId());
        $this->assertRequest('GET', $resource, $query + ['offset' => '0']);

        $this->respondWith([$resource => [['id' => '92'] + $row], 'totalCount' => 2]);
        $second = $facade->getByPagedQuery($page->next());
        self::assertCount(1, $second);
        self::assertInstanceOf($recordClass, $second[0]);
        self::assertSame(92, $second[0]->getId());
        $this->assertRequest('GET', $resource, $query + ['offset' => '1']);
    }

    #[DataProvider('resources')]
    public function testRawParametersReachTheCollectionEndpoint(
        string $resource,
        string $field,
        array $row,
        string $recordClass
    ): void {
        $this->respondWith([$resource => [$row], 'totalCount' => 11]);
        $value = $row[$field];

        $records = $this->facade($resource)->getByGetParametersAsString("$field=$value&offset=10&limit=5");

        self::assertCount(1, $records);
        self::assertInstanceOf($recordClass, $records[0]);
        self::assertSame((int) $row['id'], $records[0]->getId());
        $this->assertRequest('GET', $resource, [$field => $value, 'limit' => '5', 'offset' => '10']);
    }

    #[TestWith(['invoice'])]
    #[TestWith(['invoiceDocument'])]
    public function testEmptyResultsReturnNullForIdAndEmptyListForCollection(string $resource): void
    {
        $facade = $this->facade($resource);
        $this->respondWith([$resource => [], 'totalCount' => 0]);
        self::assertNull($facade->getById(99));
        $this->assertRequest('GET', "$resource/99");

        $this->respondWith([$resource => [], 'totalCount' => 0]);
        self::assertSame([], $facade->getAll());
        $this->assertRequest('GET', $resource, [
            'limit' => '100', 'offset' => '0', 'sort' => '[{"property":"id","direction":"ASC"}]',
        ]);
    }

    #[TestWith(['invoice'])]
    #[TestWith(['invoiceDocument'])]
    public function testMissingModelKeyIsAResponseError(string $resource): void
    {
        $this->respondWith(['totalCount' => 0]);

        $this->expectException(VetmanagerApiGatewayResponseException::class);
        $this->expectExceptionMessage("'$resource'");
        $this->facade($resource)->getById(99);
    }
}
