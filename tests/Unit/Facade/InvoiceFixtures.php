<?php

declare(strict_types=1);

namespace VetmanagerApiGateway\Unit\Facade;

final class InvoiceFixtures
{
    public const INVOICE = [
        'id' => '41',
        'client_id' => '17',
        'pet_id' => '23',
        'doctor_id' => '31',
        'status' => 'exec',
        'payment_status' => 'partial',
        'amount' => '250.50',
        'paid_amount' => '100.00',
    ];

    public const INVOICE_LIST_ITEM = self::INVOICE + [
        'client' => ['id' => '17'],
        'pet' => [
            'id' => '23',
            'type_id' => '3',
            'pet_type_data' => ['id' => '3', 'title' => 'Cat'],
        ],
        'doctor' => ['id' => '31'],
    ];

    public const DOCUMENT = [
        'id' => '51',
        'document_id' => '41',
        'good_id' => '61',
        'sale_param_id' => '71',
        'quantity' => '2.00',
        'price' => '125.25',
    ];

    public const DOCUMENT_LIST_ITEM = self::DOCUMENT + [
        'document' => self::INVOICE,
        'good' => ['id' => '61', 'title' => 'Consultation'],
        'goodSaleParam' => ['id' => '71', 'good_id' => '61'],
    ];
}
