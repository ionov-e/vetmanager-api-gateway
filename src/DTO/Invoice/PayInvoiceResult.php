<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\DTO\Invoice;

use VetmanagerApiGateway\Exception\VetmanagerApiGatewayResponseException;

final class PayInvoiceResult
{
    private function __construct(
        public readonly int $invoiceId,
        public readonly StatusEnum $status,
        public readonly float $amount,
        public readonly float $paidAmount,
        public readonly PaymentStatusEnum $paymentStatus,
        private readonly array $invoice
    ) {
    }

    /**
     * @internal
     * @throws VetmanagerApiGatewayResponseException
     */
    public static function fromResponse(array $response, int $invoiceId): self
    {
        $invoice = $response['data']['invoice'] ?? null;
        if (!is_array($invoice) || !in_array($invoice['invoice_id'] ?? null, [$invoiceId, (string)$invoiceId], true)) {
            throw new VetmanagerApiGatewayResponseException(
                'payInvoice: data.invoice не содержит ожидаемый invoice_id. Проверьте оплату перед повтором.'
            );
        }

        $paymentStatus = is_string($invoice['payment_status'] ?? null)
            ? PaymentStatusEnum::tryFrom($invoice['payment_status'])
            : null;
        $amount = $invoice['amount'] ?? null;
        $paidAmount = $invoice['paid_amount'] ?? null;
        if (($invoice['status'] ?? null) !== StatusEnum::Exec->value || $paymentStatus === null
            || !is_numeric($amount) || !is_finite((float)$amount)
            || !is_numeric($paidAmount) || !is_finite((float)$paidAmount)
        ) {
            throw new VetmanagerApiGatewayResponseException(
                'payInvoice: некорректные данные оплаты в data.invoice. Проверьте оплату перед повтором.'
            );
        }

        return new self($invoiceId, StatusEnum::Exec, (float)$amount, (float)$paidAmount, $paymentStatus, $invoice);
    }

    public function getAsArray(): array
    {
        return $this->invoice;
    }
}
