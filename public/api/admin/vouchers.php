<?php
declare(strict_types=1);

require_once __DIR__ . '/../_kernel.php';
require_once __DIR__ . '/../../../app/Services/DeliveryInput.php';
require_once __DIR__ . '/../../../app/Services/AccessControl.php';
require_once __DIR__ . '/../../../app/Services/AuditService.php';

$method = $_SERVER['REQUEST_METHOD'] ?? '';

somi_run_api(
    ['GET', 'POST'],
    ['ADMIN'],
    'promotion.manage',
    true,
    static function (PDO $db, int $admin) use ($method): array {
        AccessControl::requirePermission($db, $admin, 'ADMIN', 'promotion.manage');

        if ($method === 'GET') {
            $rows = $db->query(
                "SELECT v.*,
                    (SELECT count(*) FROM voucher_redemptions r
                     WHERE r.voucher_id = v.voucher_id) AS total_used
                 FROM vouchers v
                 ORDER BY v.created_at DESC
                 LIMIT 200"
            )->fetchAll();

            // BIGINT discounts must not cross JSON as lossy JavaScript numbers.
            foreach ($rows as &$row) $row['discount_value'] = (string) $row['discount_value'];
            unset($row);
            return [200, ['items' => $rows]];
        }

        $input = somi_json_body();
        DeliveryInput::only($input, [
            'action', 'voucher_id', 'code', 'title', 'currency_code',
            'discount_type', 'discount_value', 'min_order_minor',
            'max_discount_minor', 'usage_limit', 'per_customer_limit',
            'starts_at', 'ends_at', 'active'
        ]);

        $action = $input['action'] ?? null;

        if ($action === 'TOGGLE') {
            $id = DeliveryInput::id($input['voucher_id'] ?? null, 'voucher_id');
            $q = $db->prepare(
                'UPDATE vouchers
                 SET active = NOT active, updated_at = now()
                 WHERE voucher_id = ?
                 RETURNING voucher_id, code, active'
            );
            $q->execute([$id]);
            $item = $q->fetch();

            if (!$item) {
                throw new DeliveryApiError(404, 'VOUCHER_NOT_FOUND', 'Voucher not found.');
            }

            AuditService::record(
                $db,
                $admin,
                'ADMIN',
                'VOUCHER_TOGGLED',
                'VOUCHER',
                $id,
                [],
                ['active' => $item['active']]
            );

            return [200, ['voucher' => $item]];
        }

        if (!in_array($action, ['CREATE', 'UPDATE'], true)) {
            DeliveryInput::invalid('action');
        }

        $code = strtoupper((string)DeliveryInput::text($input['code'] ?? null, 'code', 40));
        if (!preg_match('/^[A-Z0-9_-]{3,40}$/D', $code)) {
            DeliveryInput::invalid('code');
        }

        $title = DeliveryInput::text($input['title'] ?? null, 'title', 120);
        $currency = DeliveryInput::text($input['currency_code'] ?? null, 'currency_code', 3);
        $type = DeliveryInput::text($input['discount_type'] ?? null, 'discount_type', 10);

        if (!in_array($currency, ['VND', 'USD'], true)) {
            DeliveryInput::invalid('currency_code');
        }
        if (!in_array($type, ['FIXED', 'PERCENT'], true)) {
            DeliveryInput::invalid('discount_type');
        }

        $value = DeliveryInput::id($input['discount_value'] ?? null, 'discount_value');
        if ($type === 'PERCENT' && $value > 10000) {
            DeliveryInput::invalid('discount_value');
        }

        $minimum = DeliveryInput::amount($input['min_order_minor'] ?? 0, 'min_order_minor');
        $perCustomer = DeliveryInput::integerLimit($input['per_customer_limit'] ?? 1, 'per_customer_limit');
        $maxDiscount = isset($input['max_discount_minor'])
            ? DeliveryInput::id($input['max_discount_minor'], 'max_discount_minor')
            : null;
        $usageLimit = isset($input['usage_limit']) && $input['usage_limit'] !== ''
            ? DeliveryInput::integerLimit($input['usage_limit'], 'usage_limit')
            : null;

        $startsAt = DeliveryInput::timestamp($input['starts_at'] ?? null, 'starts_at');
        $endsAt = DeliveryInput::timestamp($input['ends_at'] ?? null, 'ends_at');

        if ($endsAt <= $startsAt) {
            DeliveryInput::invalid('ends_at');
        }

        $active = $input['active'] ?? false;
        if (!is_bool($active)) {
            DeliveryInput::invalid('active');
        }

        $data = [
            'code' => $code,
            'title' => $title,
            'currency_code' => $currency,
            'discount_type' => $type,
            'discount_value' => $value,
            'min_order_minor' => $minimum,
            'max_discount_minor' => $maxDiscount,
            'usage_limit' => $usageLimit,
            'per_customer_limit' => $perCustomer,
            'starts_at' => $startsAt->format(DATE_ATOM),
            'ends_at' => $endsAt->format(DATE_ATOM),
            'active' => $active ? 'true' : 'false',
        ];

        if ($action === 'CREATE') {
            $q = $db->prepare(
                'INSERT INTO vouchers
                    (code, title, currency_code, discount_type, discount_value,
                     min_order_minor, max_discount_minor, usage_limit,
                     per_customer_limit, starts_at, ends_at, active, created_by)
                 VALUES
                    (:code, :title, :currency_code, :discount_type, :discount_value,
                     :min_order_minor, :max_discount_minor, :usage_limit,
                     :per_customer_limit, :starts_at, :ends_at, :active, :created_by)
                 RETURNING *'
            );
            $q->execute($data + ['created_by' => $admin]);
            $voucher = $q->fetch();
            $id = (int)$voucher['voucher_id'];
            $event = 'VOUCHER_CREATED';
        } else {
            $id = DeliveryInput::id($input['voucher_id'] ?? null, 'voucher_id');

            $q = $db->prepare(
                'UPDATE vouchers SET
                    code = :code,
                    title = :title,
                    currency_code = :currency_code,
                    discount_type = :discount_type,
                    discount_value = :discount_value,
                    min_order_minor = :min_order_minor,
                    max_discount_minor = :max_discount_minor,
                    usage_limit = :usage_limit,
                    per_customer_limit = :per_customer_limit,
                    starts_at = :starts_at,
                    ends_at = :ends_at,
                    active = :active,
                    updated_at = now()
                 WHERE voucher_id = :voucher_id
                 RETURNING *'
            );
            $q->execute($data + ['voucher_id' => $id]);
            $voucher = $q->fetch();

            if (!$voucher) {
                throw new DeliveryApiError(404, 'VOUCHER_NOT_FOUND', 'Voucher not found.');
            }
            $event = 'VOUCHER_UPDATED';
        }

        AuditService::record(
            $db,
            $admin,
            'ADMIN',
            $event,
            'VOUCHER',
            $id,
            [],
            ['code' => $code, 'active' => $voucher['active']]
        );

        $voucher['discount_value'] = (string) $voucher['discount_value'];
        return [$action === 'CREATE' ? 201 : 200, ['voucher' => $voucher]];
    }
);
