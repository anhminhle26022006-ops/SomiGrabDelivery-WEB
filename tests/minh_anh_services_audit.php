<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/Config/database.php';
require_once __DIR__.'/../app/Services/VoucherService.php';
require_once __DIR__.'/../app/Services/CustomerReviewService.php';
require_once __DIR__.'/../app/Services/PaymentService.php';

// Exercise real service SQL using session-local tables. Never migrate application data.
$checks = [];
function audit(string $name, callable $test): void {
    global $checks;
    try { $test(); $checks[] = ['name'=>$name, 'pass'=>true]; }
    catch (Throwable $error) {
        $checks[] = ['name'=>$name, 'pass'=>false,
            'error'=>$error instanceof DeliveryApiError ? $error->errorCode : $error->getMessage()];
    }
}
function equal($actual, $expected): void {
    if ($actual !== $expected) throw new RuntimeException('Expected '.json_encode($expected).', got '.json_encode($actual));
}
function rejects(callable $test, string $code): void {
    try { $test(); } catch (DeliveryApiError $error) { equal($error->errorCode, $code); return; }
    throw new RuntimeException('Expected rejection: '.$code);
}
final class AuditPaymentProvider implements PaymentProvider {
    public function name(): string { return 'TEST'; }
    public function assertConfigured(): void {}
    public function checkout(array $payment, string $key): array { throw new LogicException('No provider calls allowed'); }
    public function reconcile(array $payment): array { throw new LogicException('No provider calls allowed'); }
    public function refund(array $refund, array $payment, string $key): array { throw new LogicException('No provider calls allowed'); }
    public function verifyCallback(string $raw, array $headers): array { throw new LogicException('No provider calls allowed'); }
}

$db = somi_db();
$db->beginTransaction();
try {
    $db->exec('SET LOCAL search_path TO pg_temp, pg_catalog');
    $db->exec("CREATE TEMP TABLE users(user_id bigint PRIMARY KEY, full_name text, email text);
        CREATE TEMP TABLE customer_profiles(user_id bigint PRIMARY KEY);
        CREATE TEMP TABLE orders(order_id bigint PRIMARY KEY, customer_id bigint, order_code text,
            status text, currency_code text, total_charge_minor bigint CHECK(total_charge_minor>=0));
        CREATE TEMP TABLE permissions(permission_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            permission_code text UNIQUE, description text);
        CREATE TEMP TABLE roles(role_id bigint PRIMARY KEY, role_code text);
        CREATE TEMP TABLE role_permissions(role_id bigint, permission_id bigint, UNIQUE(role_id,permission_id));
        CREATE TEMP TABLE payments(payment_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,order_id bigint UNIQUE,
            request_key text,method text,amount_minor bigint,currency_code text,provider text,
            status text DEFAULT 'PENDING',provider_payment_ref text,paid_at timestamptz,
            failure_code text,updated_at timestamptz DEFAULT now());
        CREATE TEMP TABLE payment_receipts(provider text,external_id text,payload_hash text,payment_id bigint,receipt_kind text);
        CREATE TEMP TABLE payment_transactions(payment_id bigint,provider text,provider_transaction_id text,
            idempotency_key text,transaction_type text,amount_minor bigint,currency_code text,status text);
        CREATE TEMP TABLE order_status_history(order_id bigint,old_status text,new_status text,actor_id bigint,actor_kind text,note text);
        CREATE TEMP TABLE order_events(order_id bigint,event_type text,deduplication_key text UNIQUE,payload jsonb);
        CREATE TEMP TABLE audit_logs(actor_id bigint,actor_kind text,action text,entity_type text,entity_id bigint,old_value jsonb,new_value jsonb);
        CREATE TEMP TABLE background_jobs(kind text,deduplication_key text UNIQUE,payload jsonb);
        CREATE TEMP TABLE refunds(refund_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,payment_id bigint,
            order_id bigint,reason text,gross_amount_minor bigint,deducted_fee_minor bigint,refund_amount_minor bigint,
            currency_code text,provider text,request_key text,status text DEFAULT 'PENDING',
            provider_refund_id text,completed_at timestamptz,failure_code text);
        CREATE TEMP TABLE shipper_profiles(user_id bigint PRIMARY KEY, customer_rating_average numeric(3,2), customer_rating_count integer);
        CREATE TEMP TABLE order_assignments(assignment_id bigint PRIMARY KEY,order_id bigint,shipper_id bigint,assignment_status text);
        CREATE TEMP TABLE order_reviews(review_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            order_id bigint UNIQUE, customer_id bigint, shipper_id bigint,
            rating smallint CHECK(rating BETWEEN 1 AND 5), comment text, created_at timestamptz DEFAULT now());
        INSERT INTO users VALUES(1,'Customer','audit@example.invalid'),(2,'Other','other@example.invalid'),(3,'Shipper','shipper@example.invalid');
        INSERT INTO customer_profiles VALUES(1),(2);
        INSERT INTO roles VALUES(1,'ADMIN');
        INSERT INTO orders VALUES(1,1,'AUDIT-DELIVERED','DELIVERED','VND',10000),
            (2,1,'AUDIT-PENDING','PENDING_PAYMENT','VND',0);
        INSERT INTO shipper_profiles VALUES(3,0,0);
        INSERT INTO order_assignments VALUES(1,1,3,'COMPLETED');");
    $db->exec('ALTER TABLE orders ADD COLUMN paid_at timestamptz, ADD COLUMN updated_at timestamptz,
        ADD COLUMN cancellation_fee_minor bigint DEFAULT 1000, ADD COLUMN return_fee_minor bigint DEFAULT 1000');
    $sql = file_get_contents(__DIR__.'/../database/migrations/20261130_sqa_qc_features.sql');
    $sql = preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m', '', $sql);
    $db->exec(str_replace('CREATE TABLE ', 'CREATE TEMP TABLE ', $sql));
    $db->exec("INSERT INTO vouchers(code,title,currency_code,discount_type,discount_value,min_order_minor,
        per_customer_limit,starts_at,ends_at,active) VALUES
        ('AUDIT10','Audit fixed','VND','FIXED',1000,0,1,now()-interval '1 day',now()+interval '1 day',true),
        ('AUDITFREE','Audit free','VND','PERCENT',10000,0,1,now()-interval '1 day',now()+interval '1 day',true),
        ('AUDITOFF','Audit disabled','VND','FIXED',1000,0,1,now()-interval '1 day',now()+interval '1 day',false);");
    audit('fixed voucher computes exact discount', function() use($db) {
        equal(VoucherService::preview($db,1,' audit10 ','10000','VND')['discount_minor'],'1000');
    });
    audit('disabled voucher is rejected', fn()=>rejects(fn()=>VoucherService::preview($db,1,'AUDITOFF','10000','VND'),'VOUCHER_UNAVAILABLE'));
    audit('currency mismatch is rejected', fn()=>rejects(fn()=>VoucherService::preview($db,1,'AUDIT10','10000','USD'),'VOUCHER_CURRENCY_MISMATCH'));
    audit('voucher redemption enforces per-customer usage', function() use($db) {
        $voucher=VoucherService::preview($db,1,'AUDIT10','10000','VND');
        VoucherService::redeem($db,1,1,$voucher);
        rejects(fn()=>VoucherService::preview($db,1,'AUDIT10','10000','VND'),'VOUCHER_ALREADY_USED');
    });
    audit('100 percent voucher leaves a payable order', function() use($db) {
        $voucher=VoucherService::preview($db,1,'AUDITFREE','10000','VND');
        equal(bcsub('10000',$voucher['discount_minor'],0),'0');
        // Existing order represents the exact zero total produced by OrderQuoteService.
        $service=new PaymentService($db,new AuditPaymentProvider());
        $payment=$service->create(1,2,'CARD','audit-free-payment');
        equal($payment['provider'],'NO_CHARGE');
        equal($payment['status'],'PAID');
        equal($db->query('SELECT status FROM orders WHERE order_id=2')->fetchColumn(),'SEARCHING_SHIPPER');
        equal($service->create(1,2,'CARD','audit-free-payment')['payment_id'],$payment['payment_id']);
        equal((int)$db->query('SELECT count(*) FROM payment_transactions')->fetchColumn(),1);
        equal((int)$db->query('SELECT count(*) FROM order_status_history')->fetchColumn(),1);
        equal((int)$db->query('SELECT count(*) FROM background_jobs')->fetchColumn(),0);
        rejects(fn()=>$service->create(1,2,'CARD','audit-other-key'),'PAYMENT_ALREADY_EXISTS');
    });
    $reviews = new CustomerReviewService($db);
    audit('delivered assigned order is eligible', function() use($reviews) {
        $detail=$reviews->detail(1,'AUDIT-DELIVERED');
        equal($detail['eligible'],true);
        equal($detail['shipper']['rating_average'],null);
        equal($detail['shipper']['rating_count'],0);
    });
    audit('review cannot read another customer order', fn()=>rejects(fn()=>$reviews->detail(2,'AUDIT-DELIVERED'),'ORDER_NOT_FOUND'));
    audit('review cannot be created for pending order', fn()=>rejects(fn()=>$reviews->create(1,'AUDIT-PENDING',5,[],null),'REVIEW_NOT_ALLOWED'));
    audit('invalid rating is rejected', fn()=>rejects(fn()=>$reviews->create(1,'AUDIT-DELIVERED',6,[],null),'INVALID_RATING'));
    audit('review saves tags and updates shipper score', function() use($db,$reviews) {
        $result=$reviews->create(1,'AUDIT-DELIVERED',4,['On time','On time'],'Audit only');
        equal($result['review']['tags'],['On time']);
        equal((int)$db->query('SELECT customer_rating_count FROM shipper_profiles WHERE user_id=3')->fetchColumn(),1);
        equal($reviews->detail(1,'AUDIT-DELIVERED')['eligible'],false);
    });
    audit('duplicate review is rejected', fn()=>rejects(fn()=>$reviews->create(1,'AUDIT-DELIVERED',5,[],null),'REVIEW_ALREADY_EXISTS'));
    audit('voucher admin accepts zero minimum allowed by schema and form', function() {
        equal(DeliveryInput::amount(0,'min_order_minor'),'0');
        equal(DeliveryInput::amount('0','min_order_minor'),'0');
        equal(DeliveryInput::amount('9223372036854775807','min_order_minor'),'9223372036854775807');
        foreach ([-1,1.5,'1.5','bad',true,'9223372036854775808'] as $bad) {
            rejects(fn()=>DeliveryInput::amount($bad,'min_order_minor'),'VALIDATION_ERROR');
        }
    });
    audit('zero-charge cancellation completes without refund provider job', function() use($db) {
        $db->exec("UPDATE orders SET status='CANCELLED' WHERE order_id=2");
        $service=new PaymentService($db,new AuditPaymentProvider());
        $refund=$service->requestRefund(2,'CUSTOMER_CANCELLATION','audit-zero-refund');
        equal($refund['status'],'SUCCEEDED');
        equal((string)$refund['refund_amount_minor'],'0');
        equal((string)$refund['deducted_fee_minor'],'0');
        equal($service->requestRefund(2,'CUSTOMER_CANCELLATION','audit-zero-refund')['refund_id'],$refund['refund_id']);
        rejects(fn()=>$service->requestRefund(2,'CUSTOMER_CANCELLATION','audit-other-refund'),'REFUND_ALREADY_RESERVED');
        equal((int)$db->query('SELECT count(*) FROM refunds')->fetchColumn(),1);
        equal((int)$db->query('SELECT count(*) FROM background_jobs')->fetchColumn(),0);
    });
    audit('canonical migration runner includes new feature schema', function() {
        $runner=file_get_contents(__DIR__.'/../database/migrate-customer-orders.php');
        if(!str_contains($runner,'20261130_sqa_qc_features')) throw new RuntimeException('New migration absent from canonical runner');
    });
} finally {
    $db->rollBack();
}
echo json_encode(['checks'=>$checks,'persistent_database_writes'=>0,'provider_requests'=>0],JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE).PHP_EOL;
exit(count(array_filter($checks,fn($check)=>!$check['pass'])) ? 1 : 0);
