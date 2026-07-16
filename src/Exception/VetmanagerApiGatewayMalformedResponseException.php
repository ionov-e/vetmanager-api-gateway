<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Exception;

final class VetmanagerApiGatewayMalformedResponseException extends VetmanagerApiGatewayResponseException
{
    public const REASON_INVALID_JSON = 'invalid_json';
    public const REASON_UNEXPECTED_DECODED_TYPE = 'unexpected_decoded_type';
    public const REASON_MISSING_SUCCESS = 'missing_success';

    public function __construct(
        string $requestInfo,
        public readonly int $responseStatus,
        public readonly string $contentType,
        public readonly int $bodyLength,
        public readonly string $bodyHash,
        public readonly string $reason,
        public readonly ?string $jsonError,
        public readonly string $decodedType,
    ) {
        $jsonErrorInfo = is_null($jsonError) ? '' : ", ошибка JSON: {$jsonError}";
        $contentTypeInfo = $contentType === '' ? 'не указан' : $contentType;

        parent::__construct(
            $requestInfo
            . "Некорректный ответ Vetmanager API: причина: {$reason}, статус: {$responseStatus}, "
            . "Content-Type: {$contentTypeInfo}, длина тела: {$bodyLength}, SHA-256: {$bodyHash}, "
            . "тип результата: {$decodedType}{$jsonErrorInfo}"
        );
    }
}
