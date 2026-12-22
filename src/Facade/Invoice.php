<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Facade;

use Otis22\VetmanagerRestApi\Query\Builder;
use Otis22\VetmanagerRestApi\Query\PagedQuery;
use VetmanagerApiGateway\ActiveRecord;
use VetmanagerApiGateway\ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctorAndDocuments;
use VetmanagerApiGateway\DTO\Invoice\CreateInvoiceResult;
use VetmanagerApiGateway\DTO\Invoice\PayInvoiceResult;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayException;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayInvoiceWriteException;
use VetmanagerApiGateway\Exception\VetmanagerApiGatewayRequestException;
use VetmanagerApiGateway\Facade\Interface\AllRequestsInterface;

class Invoice extends AbstractFacade implements AllRequestsInterface
{
    /** @return class-string<ActiveRecord\Invoice\InvoiceOnly> */
    public static function getBasicActiveRecord(): string
    {
        return ActiveRecord\Invoice\InvoiceOnly::class;
    }

    /** @inheritDoc */
    public function fromSingleModelAsArray(array $modelAsArray): ActiveRecord\Invoice\AbstractInvoice
    {
        return $this->activeRecordFactory->getFromSingleModelAsArray($modelAsArray, self::getBasicActiveRecord());
    }

    /** @inheritDoc
     * @return ActiveRecord\Invoice\AbstractInvoice[]
     */
    public function fromMultipleModelsAsArrays(array $modelsAsArray): array
    {
        return $this->activeRecordFactory->getFromMultipleModelsAsArray($modelsAsArray, self::getBasicActiveRecord());
    }

    /** @throws VetmanagerApiGatewayException */
    public function getById(int $id): ?ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctorAndDocuments
    {
        return $this->protectedGetById(InvoicePlusClientAndPetAndDoctorAndDocuments::class, $id);
    }

    /**
     * @return ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctor[]
     * @throws VetmanagerApiGatewayException
     */
    public function getAll(int $maxLimitOfReturnedModels = 100): array
    {
        return $this->protectedGetAll(ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctor::class, $maxLimitOfReturnedModels);
    }

    /**
     * @return ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctor[]
     * @throws VetmanagerApiGatewayException
     */
    public function getByPagedQuery(PagedQuery $pagedQuery, int $maxLimitOfReturnedModels = 100): array
    {
        return $this->protectedGetByPagedQuery(ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctor::class, $pagedQuery, $maxLimitOfReturnedModels);
    }

    /** @return ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctor[]
     * @throws VetmanagerApiGatewayException
     */
    public function getByQueryBuilder(Builder $builder, int $maxLimitOfReturnedModels = 100, int $pageNumber = 0): array
    {
        return $this->protectedGetByQueryBuilder(ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctor::class, $builder, $maxLimitOfReturnedModels, $pageNumber);
    }

    /** @throws VetmanagerApiGatewayException */
    public function getByGetParametersAsString(string $getParameters): array
    {
        return $this->protectedGetByGetParametersAsString(ActiveRecord\Invoice\InvoicePlusClientAndPetAndDoctor::class, $getParameters);
    }

    /** @throws VetmanagerApiGatewayException */
    public function getNewEmpty(): ActiveRecord\Invoice\InvoiceOnly
    {
        return $this->protectedGetNewEmpty();
    }

    /**
     * @param int|string $userId ID пользователя, создающего счёт по API-ключу. Может отличаться от врача.
     * @param array $invoiceData Содержимое invoice_data. Поле goods принимает список позиций или его JSON.
     * @throws VetmanagerApiGatewayException
     */
    public function createInvoice(mixed $userId, array $invoiceData): CreateInvoiceResult
    {
        $userId = self::positiveId($userId, 'user_id', __FUNCTION__);
        $response = $this->activeRecordFactory->apiService->createInvoice($userId, $invoiceData);
        return CreateInvoiceResult::fromResponse($response);
    }

    /**
     * Кассу выбирает сервер по пользователю и клинике. Степень оплаты определяет paymentStatus.
     * Параметры mixed сохраняют исходные значения даже при вызове без strict_types.
     * @param int|string $userId
     * @param int|string $clinicId
     * @param int|string $clientId
     * @param int|string $invoiceId
     * @param int|float|string $amount Вносимая сумма, включая ноль.
     * @throws VetmanagerApiGatewayException
     */
    public function payInvoice(
        mixed $userId,
        mixed $clinicId,
        mixed $clientId,
        mixed $invoiceId,
        mixed $amount
    ): PayInvoiceResult {
        $invoiceId = self::positiveId($invoiceId, 'invoice_id', __FUNCTION__);
        $response = $this->activeRecordFactory->apiService->payInvoice(
            self::positiveId($userId, 'user_id', __FUNCTION__),
            self::positiveId($clinicId, 'clinic_id', __FUNCTION__),
            self::positiveId($clientId, 'client_id', __FUNCTION__),
            $invoiceId,
            self::paymentAmount($amount)
        );
        return PayInvoiceResult::fromResponse($response, $invoiceId);
    }

    /** @throws VetmanagerApiGatewayRequestException */
    private static function positiveId(mixed $id, string $field, string $operation): int
    {
        if (is_int($id) || is_string($id)) {
            $value = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($value !== false) {
                return $value;
            }
        }

        throw new VetmanagerApiGatewayRequestException("$operation: $field должен быть положительным целым числом.");
    }

    /** @throws VetmanagerApiGatewayRequestException */
    private static function paymentAmount(mixed $amount): int|float|string
    {
        $value = is_string($amount) ? str_replace(',', '.', trim($amount)) : $amount;
        if (!is_numeric($value) || !is_finite((float)$value) || (float)$value < 0 || (float)$value >= 1e15) {
            throw new VetmanagerApiGatewayRequestException('payInvoice: недопустимое значение amount.');
        }

        return $amount;
    }

    /**
     * @deprecated Используйте createInvoice() для создания счёта с позициями.
     * @throws VetmanagerApiGatewayInvoiceWriteException
     */
    public function createNewUsingArray(array $modelAsArray): ActiveRecord\Invoice\InvoiceOnly
    {
        throw new VetmanagerApiGatewayInvoiceWriteException('POST', ActiveRecord\Invoice\AbstractInvoice::getRouteKey());
    }

    /**
     * @deprecated REST API не поддерживает прямое изменение счетов и их позиций.
     * @throws VetmanagerApiGatewayInvoiceWriteException
     */
    public function updateUsingIdAndArray(int $id, array $modelAsArray): ActiveRecord\Invoice\InvoiceOnly
    {
        throw new VetmanagerApiGatewayInvoiceWriteException('PUT', ActiveRecord\Invoice\AbstractInvoice::getRouteKey());
    }

    /**
     * @deprecated REST API не поддерживает прямое удаление счетов и их позиций.
     * @throws VetmanagerApiGatewayInvoiceWriteException
     */
    public function delete(int $id): void
    {
        throw new VetmanagerApiGatewayInvoiceWriteException('DELETE', ActiveRecord\Invoice\AbstractInvoice::getRouteKey());
    }
}
