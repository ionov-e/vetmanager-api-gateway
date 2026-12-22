<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\ActiveRecord;

use VetmanagerApiGateway\Exception\VetmanagerApiGatewayInvoiceWriteException;

/** @internal */
trait RejectsDirectInvoiceWrites
{
    /**
     * @deprecated Для создания счёта с позициями используйте метод REST API createInvoice.
     * @throws VetmanagerApiGatewayInvoiceWriteException
     */
    public function create(): self
    {
        throw new VetmanagerApiGatewayInvoiceWriteException('POST', self::getRouteKey());
    }

    /**
     * @deprecated REST API не поддерживает прямое изменение счетов и их позиций.
     * @throws VetmanagerApiGatewayInvoiceWriteException
     */
    public function update(): self
    {
        throw new VetmanagerApiGatewayInvoiceWriteException('PUT', self::getRouteKey());
    }

    /**
     * @deprecated REST API не поддерживает прямое удаление счетов и их позиций.
     * @throws VetmanagerApiGatewayInvoiceWriteException
     */
    public function delete(): void
    {
        throw new VetmanagerApiGatewayInvoiceWriteException('DELETE', self::getRouteKey());
    }
}
