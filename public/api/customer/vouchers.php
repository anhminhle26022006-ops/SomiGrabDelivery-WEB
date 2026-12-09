<?php
declare(strict_types=1);

require_once __DIR__ . '/../_delivery.php';
require_once __DIR__ . '/../../../app/Services/VoucherService.php';

delivery_run(['GET', 'POST'], 'order.create', false, static function (PDO $db, int $customerId): array {
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
        DeliveryInput::only($_GET, ['quote_id']);
        $quoteId = DeliveryInput::text($_GET['quote_id'] ?? null, 'quote_id', 32);
        return [200, [
            'items' => VoucherService::availableForQuote($db, $customerId, $quoteId),
        ]];
    }

    $input = delivery_body();
    DeliveryInput::only($input, ['code', 'subtotal_minor', 'currency_code']);

    $code = DeliveryInput::text($input['code'] ?? null, 'code', 40);
    $subtotal = DeliveryInput::text($input['subtotal_minor'] ?? null, 'subtotal_minor', 15);
    $currency = DeliveryInput::text($input['currency_code'] ?? null, 'currency_code', 3);

    if (!in_array($currency, ['VND', 'USD'], true)) {
        DeliveryInput::invalid('currency_code');
    }

    return [200, [
        'voucher' => VoucherService::preview(
            $db,
            $customerId,
            $code,
            $subtotal,
            $currency
        ),
    ]];
});
