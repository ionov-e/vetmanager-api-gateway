<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Exception;

final class VetmanagerApiGatewayInvoiceWriteException extends VetmanagerApiGatewayRequestException
{
    public function __construct(public readonly string $method, public readonly string $resource)
    {
        $message = "Vetmanager REST API не поддерживает прямой запрос $method /rest/api/$resource.";
        if ($method === 'POST') {
            $message .= ' Для создания счёта с позициями используйте метод REST API createInvoice.';
        }

        parent::__construct($message);
    }
}
