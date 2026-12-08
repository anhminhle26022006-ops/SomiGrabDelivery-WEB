<?php
declare(strict_types=1);
require_once __DIR__ . '/AccessControl.php';

/** Deterministic read-only lookup; private order data is never sent to an LLM. */
final class AssistantOrderLookup
{
    public static function reply(PDO $db, int $owner, string $message, string $language): ?string
    {
        $code = null;
        if (preg_match('/(?<![A-Za-z0-9-])((?:SOMI|HTTP)-[A-Za-z0-9-]{1,64})(?![A-Za-z0-9-])/i', $message, $match)) {
            $code = strtoupper($match[1]);
        }
        $intent = $code !== null || preg_match('/(?:đơn\s*(?:hàng)?\s*của\s*(?:tôi|mình)|tra\s*cứu\s*đơn|my\s*orders?|track\s*(?:my\s*)?order)/iu', $message);
        if (!$intent) return null;
        AccessControl::requirePermission($db, $owner, 'CUSTOMER', 'order.read_own');
        $sql = 'SELECT order_code,status,created_at,currency_code,total_charge_minor::text AS fee FROM orders WHERE customer_id = :owner';
        $params = ['owner' => $owner];
        if ($code !== null) { $sql .= ' AND order_code = :code'; $params['code'] = $code; }
        $q = $db->prepare($sql . ' ORDER BY order_id DESC LIMIT 5');
        $q->execute($params);
        $orders = $q->fetchAll(PDO::FETCH_ASSOC);
        $en = $language === 'en';
        if (!$orders) return $en ? 'No matching order found in your account.' : 'Không tìm thấy đơn phù hợp trong tài khoản của bạn.';
        $lines = [$en ? 'Your orders (up to 5 most recent):' : 'Đơn của bạn (tối đa 5 đơn gần nhất):'];
        foreach ($orders as $order) {
            $lines[] = $order['order_code'] . ' | ' . $order['status'] . ' | ' . $order['created_at'] . ' | ' . $order['fee'] . ' ' . $order['currency_code'] . ($en ? ' (minor units)' : ' (đơn vị tiền nhỏ nhất)');
        }
        $lines[] = $en ? 'Open Orders for details. This assistant cannot change or cancel orders.' : 'Mở mục Đơn hàng để xem chi tiết. Trợ lý không thay đổi hoặc hủy đơn.';
        return implode("\n", $lines);
    }
}
