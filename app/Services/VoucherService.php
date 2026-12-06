<?php
declare(strict_types=1);

require_once __DIR__ . '/DeliveryApiError.php';
require_once __DIR__ . '/DeliveryInput.php';

final class VoucherService
{
    public static function preview(
        PDO $db,
        int $customerId,
        string $code,
        string $subtotalMinor,
        string $currency,
        ?int $now = null
    ): array {
        $now ??= time();
        $code = strtoupper(trim($code));
        if (!preg_match('/^[A-Z0-9_-]{3,40}$/D', $code)) {
            throw new DeliveryApiError(422, 'INVALID_VOUCHER', 'Voucher code is invalid.');
        }
        if (!preg_match('/^[0-9]{1,15}$/D', $subtotalMinor)) {
            DeliveryInput::invalid('subtotal_minor');
        }

        $q = $db->prepare(
            "SELECT v.*,
                (SELECT count(*) FROM voucher_redemptions r
                 WHERE r.voucher_id = v.voucher_id) AS total_used,
                (SELECT count(*) FROM voucher_redemptions r
                 WHERE r.voucher_id = v.voucher_id
                   AND r.customer_id = :customer) AS customer_used
             FROM vouchers v
             WHERE v.code = :code"
        );
        $q->execute(['code' => $code, 'customer' => $customerId]);
        $voucher = $q->fetch();

        if (!$voucher || !$voucher['active']) {
            throw new DeliveryApiError(422, 'VOUCHER_UNAVAILABLE', 'This voucher is unavailable.');
        }
        if ($voucher['currency_code'] !== $currency) {
            throw new DeliveryApiError(422, 'VOUCHER_CURRENCY_MISMATCH', 'Voucher currency does not match.');
        }
        if (strtotime($voucher['starts_at']) > $now || strtotime($voucher['ends_at']) <= $now) {
            throw new DeliveryApiError(422, 'VOUCHER_EXPIRED', 'This voucher is not currently valid.');
        }
        if (bccomp($subtotalMinor, (string)$voucher['min_order_minor'], 0) < 0) {
            throw new DeliveryApiError(422, 'VOUCHER_MINIMUM_NOT_MET', 'Order total does not meet the voucher minimum.');
        }
        if ($voucher['usage_limit'] !== null && (int)$voucher['total_used'] >= (int)$voucher['usage_limit']) {
            throw new DeliveryApiError(422, 'VOUCHER_LIMIT_REACHED', 'This voucher has reached its usage limit.');
        }
        if ((int)$voucher['customer_used'] >= (int)$voucher['per_customer_limit']) {
            throw new DeliveryApiError(422, 'VOUCHER_ALREADY_USED', 'You have reached the usage limit for this voucher.');
        }

        if ($voucher['discount_type'] === 'PERCENT') {
            $discount = bcdiv(
                bcmul($subtotalMinor, (string)$voucher['discount_value'], 0),
                '10000',
                0
            );
        } else {
            $discount = (string)$voucher['discount_value'];
        }

        if ($voucher['max_discount_minor'] !== null &&
            bccomp($discount, (string)$voucher['max_discount_minor'], 0) > 0) {
            $discount = (string)$voucher['max_discount_minor'];
        }
        if (bccomp($discount, $subtotalMinor, 0) > 0) {
            $discount = $subtotalMinor;
        }

        return [
             'voucher_id' => (string)$voucher['voucher_id'],
             'code' => $voucher['code'],
             'title' => $voucher['title'],
             'currency_code' => $voucher['currency_code'],
             'subtotal_minor' => $subtotalMinor,
             'discount_minor' => $discount,
        ];
    }

    public static function redeem(
        PDO $db,
        int $customerId,
        int $orderId,
        array $quotedVoucher
    ): void {
        if (!$db->inTransaction()) {
            throw new LogicException('Voucher redemption requires a transaction.');
        }

        $q = $db->prepare('SELECT code FROM vouchers WHERE voucher_id = ? FOR UPDATE');
        $q->execute([(int)$quotedVoucher['voucher_id']]);
        $code = $q->fetchColumn();
        if (!$code) {
            throw new DeliveryApiError(409, 'VOUCHER_CHANGED', 'Voucher is no longer available.');
        }

        $fresh = self::preview(
            $db,
            $customerId,
            (string)$code,
            (string)$quotedVoucher['subtotal_minor'],
            (string)$quotedVoucher['currency_code']
        );

        if (bccomp($fresh['discount_minor'], (string)$quotedVoucher['discount_minor'], 0) !== 0) {
            throw new DeliveryApiError(409, 'VOUCHER_CHANGED', 'Voucher terms changed. Request a new quote.');
        }

        $q = $db->prepare(
            'INSERT INTO voucher_redemptions
                (voucher_id, customer_id, order_id, discount_minor)
             VALUES (?, ?, ?, ?)'
        );
        $q->execute([
            (int)$quotedVoucher['voucher_id'],
            $customerId,
            $orderId,
            $fresh['discount_minor'],
        ]);
    }
}