<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit\Facade;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use VetmanagerApiGateway\ActiveRecord\Invoice\AbstractInvoice;
use VetmanagerApiGateway\ActiveRecord\Invoice\InvoiceOnly;
use VetmanagerApiGateway\ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctorAndDocuments;
use VetmanagerApiGateway\ActiveRecord\InvoiceDocument\AbstractInvoiceDocument;
use VetmanagerApiGateway\ActiveRecord\InvoiceDocument\InvoiceDocumentOnly;
use VetmanagerApiGateway\ActiveRecord\InvoiceDocument\InvoiceDocumentPlusGoodSaleParamAndUnitAndInvoiceAndGoodWithPartyInfoAndMinMax as DocumentDetails;
use VetmanagerApiGateway\DTO\Invoice\InvoiceOnlyDto;
use VetmanagerApiGateway\DTO\InvoiceDocument\InvoiceDocumentOnlyDto;
use VetmanagerApiGateway\DTO\InvoiceDocument\InvoiceDocumentPlusGoodSaleParamAndUnitAndInvoiceAndGoodDto as DocumentWithRelationsDto;
use VetmanagerApiGateway\DTO\InvoiceDocument\InvoiceDocumentPlusGoodSaleParamAndUnitAndInvoiceAndGoodWithPartyInfoAndMinMaxDto as DocumentDetailsDto;
use VetmanagerApiGateway\Facade\Invoice;
use VetmanagerApiGateway\Facade\InvoiceDocument;

#[CoversNothing]
final class InvoiceCompatibilityTest extends TestCase
{
    public static function legacyWrites(): iterable
    {
        foreach ([Invoice::class => InvoiceOnly::class, InvoiceDocument::class => InvoiceDocumentOnly::class] as $facade => $record) {
            yield "$facade::createNewUsingArray" => [$facade, 'createNewUsingArray', ['modelAsArray' => 'array'], $record];
            yield "$facade::updateUsingIdAndArray" => [$facade, 'updateUsingIdAndArray', ['id' => 'int', 'modelAsArray' => 'array'], $record];
            yield "$facade::delete" => [$facade, 'delete', ['id' => 'int'], 'void'];
        }

        foreach ([AbstractInvoice::class, AbstractInvoiceDocument::class] as $class) {
            yield "$class::create" => [$class, 'create', [], 'self'];
            yield "$class::update" => [$class, 'update', [], 'self'];
            yield "$class::delete" => [$class, 'delete', [], 'void'];
        }
    }

    #[DataProvider('legacyWrites')]
    public function testDirectWritesKeepTheirSignaturesAndAreDeprecated(
        string $class,
        string $name,
        array $parameters,
        string $returnType
    ): void {
        $method = new ReflectionMethod($class, $name);
        self::assertStringContainsString('@deprecated', (string)$method->getDocComment());
        self::assertSame(count($parameters), $method->getNumberOfRequiredParameters());
        self::assertSignature($method, $parameters, $returnType);
    }

    public static function reads(): iterable
    {
        foreach ([Invoice::class => InvoicePlusClientAndPetAndDoctorAndDocuments::class, InvoiceDocument::class => DocumentDetails::class] as $facade => $details) {
            yield "$facade::getById" => [$facade, 'getById', ['id' => 'int'], '?' . $details];
            yield "$facade::getAll" => [$facade, 'getAll', ['maxLimitOfReturnedModels' => 'int'], 'array'];
        }

        foreach (['getPaidAmount', 'getDiscount'] as $name) {
            yield "invoice::$name" => [AbstractInvoice::class, $name, [], 'float'];
            yield "invoice DTO::$name" => [InvoiceOnlyDto::class, $name, [], '?float'];
        }

        yield 'document::getPrice' => [AbstractInvoiceDocument::class, 'getPrice', [], 'float'];
        yield 'document::getQuantity' => [AbstractInvoiceDocument::class, 'getQuantity', [], '?float'];
        foreach ([InvoiceDocumentOnlyDto::class, DocumentWithRelationsDto::class] as $class) {
            yield "$class::getPrice" => [$class, 'getPrice', [], '?float'];
            yield "$class::getQuantity" => [$class, 'getQuantity', [], '?float'];
        }

        foreach (['getMinPrice', 'getMaxPrice', 'getMinPriceInPercents', 'getMaxPriceInPercents'] as $name) {
            yield "document::$name" => [AbstractInvoiceDocument::class, $name, [], 'float'];
            yield "document DTO::$name" => [DocumentDetailsDto::class, $name, [], 'float'];
        }
    }

    #[DataProvider('reads')]
    public function testReadsKeepTheirSignaturesAndRemainSupported(
        string $class,
        string $name,
        array $parameters,
        string $returnType
    ): void {
        $method = new ReflectionMethod($class, $name);
        self::assertStringNotContainsString('@deprecated', (string)$method->getDocComment());
        self::assertSignature($method, $parameters, $returnType);
        if ($name === 'getAll') {
            self::assertSame(100, $method->getParameters()[0]->getDefaultValue());
        } else {
            self::assertSame(count($parameters), $method->getNumberOfRequiredParameters());
        }
    }

    private static function assertSignature(ReflectionMethod $method, array $parameters, string $returnType): void
    {
        self::assertTrue($method->isPublic());
        self::assertFalse($method->isStatic());
        self::assertSame($returnType, (string)$method->getReturnType());
        $actual = [];
        foreach ($method->getParameters() as $parameter) {
            self::assertFalse($parameter->isPassedByReference());
            self::assertFalse($parameter->isVariadic());
            $actual[$parameter->getName()] = (string)$parameter->getType();
        }
        self::assertSame($parameters, $actual);
    }
}
