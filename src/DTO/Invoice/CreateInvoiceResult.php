<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\DTO\Invoice;

use VetmanagerApiGateway\Exception\VetmanagerApiGatewayResponseException;

final class CreateInvoiceResult
{
    private function __construct(
        public readonly int $invoiceId,
        public readonly float $amount,
        public readonly float $paidAmount,
        public readonly StatusEnum $status,
        public readonly int $creatorId,
        public readonly string $description,
        private readonly array $invoice
    ) {
    }

    /**
     * @internal
     * @throws VetmanagerApiGatewayResponseException
     */
    public static function fromResponse(array $response): self
    {
        $invoice = $response['data']['invoice'] ?? null;
        if (!is_array($invoice) || array_is_list($invoice)) {
            throw new VetmanagerApiGatewayResponseException(
                'createInvoice: ожидался объект data.invoice. Проверьте создание счёта перед повтором.'
            );
        }

        $id = $invoice['invoice_id'] ?? null;
        if (!is_int($id) || $id <= 0) {
            throw new VetmanagerApiGatewayResponseException(
                'createInvoice: в ответе нет корректного data.invoice.invoice_id. Проверьте создание счёта перед повтором.'
            );
        }

        $status = is_string($invoice['status'] ?? null) ? StatusEnum::tryFrom($invoice['status']) : null;
        $creatorId = $invoice['creator_id'] ?? null;
        $description = $invoice['description'] ?? null;
        $amount = $invoice['amount'] ?? null;
        $paidAmount = $invoice['paid_amount'] ?? null;
        if ($status === null || !is_int($creatorId) || $creatorId <= 0 || !is_string($description)
            || !is_numeric($amount) || !is_finite((float)$amount)
            || !is_numeric($paidAmount) || !is_finite((float)$paidAmount)
        ) {
            throw new VetmanagerApiGatewayResponseException(
                "createInvoice: некорректные данные сохранённого счёта в data.invoice (invoice_id=$id)."
            );
        }

        return new self($id, (float)$amount, (float)$paidAmount, $status, $creatorId, $description, $invoice);
    }

    /** Полное содержимое data.invoice, включая обработанные сервером позиции goods. */
    public function getAsArray(): array
    {
        return $this->invoice;
    }
}
