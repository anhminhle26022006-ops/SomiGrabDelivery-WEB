<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../app/Config/database.php';

$checks = 0;
function migrationCheck(bool $ok, string $label): void {
    global $checks;
    if (!$ok) throw new RuntimeException($label);
    $checks++;
}

$db = null;
try {
    $runner = file_get_contents(__DIR__.'/../database/migrate-customer-orders.php');
    migrationCheck(str_contains($runner, "'20261130_sqa_qc_features'"), 'Feature migration registered in canonical runner');
    $db = somi_db();
    $db->beginTransaction();
    $db->exec('SET LOCAL search_path TO pg_temp, pg_catalog');
    $db->exec("CREATE TEMP TABLE users(user_id bigint PRIMARY KEY);
        CREATE TEMP TABLE customer_profiles(user_id bigint PRIMARY KEY);
        CREATE TEMP TABLE orders(order_id bigint PRIMARY KEY);
        CREATE TEMP TABLE order_reviews(review_id bigint PRIMARY KEY, comment text);
        CREATE TEMP TABLE permissions(permission_id bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
            permission_code text UNIQUE, description text);
        CREATE TEMP TABLE roles(role_id bigint PRIMARY KEY, role_code text);
        CREATE TEMP TABLE role_permissions(role_id bigint, permission_id bigint, UNIQUE(role_id,permission_id));
        INSERT INTO users VALUES(1);
        INSERT INTO customer_profiles VALUES(1);
        INSERT INTO orders VALUES(1);
        INSERT INTO order_reviews VALUES(1,'Existing review');
        INSERT INTO roles VALUES(1,'ADMIN'),(2,'CUSTOMER');");
    $sql = file_get_contents(__DIR__.'/../database/migrations/20261130_sqa_qc_features.sql');
    // Keep all writes session-local and keep this test's rollback boundary intact.
    $sql = preg_replace('/^BEGIN;\s*|^COMMIT;\s*|^SET LOCAL search_path[^;]+;\s*/m', '', $sql);
    $sql = str_replace('CREATE TABLE ', 'CREATE TEMP TABLE ', $sql);
    $db->exec($sql);
    migrationCheck($db->query('SHOW search_path')->fetchColumn() === 'pg_temp, pg_catalog', 'Isolated test search path');
    migrationCheck((int)$db->query("SELECT count(*) FROM pg_class WHERE relnamespace=pg_my_temp_schema() AND relname IN ('vouchers','voucher_redemptions')")->fetchColumn() === 2, 'Both voucher tables created in temporary schema');
    migrationCheck($db->query('SELECT tags::text FROM order_reviews WHERE review_id=1')->fetchColumn() === '[]', 'Existing review receives empty tags');
    migrationCheck($db->query('SELECT comment FROM order_reviews WHERE review_id=1')->fetchColumn() === 'Existing review', 'Existing review preserved');
    migrationCheck((int)$db->query("SELECT count(*) FROM role_permissions rp JOIN permissions p USING(permission_id) WHERE role_id=1 AND permission_code='promotion.manage'")->fetchColumn() === 1, 'Admin receives promotion permission');
    migrationCheck((int)$db->query('SELECT count(*) FROM role_permissions WHERE role_id=2')->fetchColumn() === 0, 'Customer receives no admin permission');
    $db->exec("INSERT INTO vouchers(code,title,currency_code,discount_type,discount_value,starts_at,ends_at)
        VALUES('MIGRATION_TEST','Existing voucher','VND','FIXED',1000,now(),now()+interval '1 day');
        INSERT INTO voucher_redemptions(voucher_id,customer_id,order_id,discount_minor) VALUES(1,1,1,1000);
        UPDATE order_reviews SET tags='[\"On time\"]' WHERE review_id=1;");
    // Also supports installations that already applied this SQL manually.
    $db->exec($sql);
    migrationCheck((int)$db->query('SELECT count(*) FROM vouchers')->fetchColumn() === 1, 'Rerun preserves voucher');
    migrationCheck((int)$db->query('SELECT count(*) FROM voucher_redemptions')->fetchColumn() === 1, 'Rerun preserves redemption');
    migrationCheck(json_decode($db->query('SELECT tags FROM order_reviews WHERE review_id=1')->fetchColumn(), true) === ['On time'], 'Rerun preserves review tags');
    migrationCheck((int)$db->query("SELECT count(*) FROM permissions WHERE permission_code='promotion.manage'")->fetchColumn() === 1, 'Permission not duplicated');
    migrationCheck((int)$db->query('SELECT count(*) FROM role_permissions WHERE role_id=1')->fetchColumn() === 1, 'Admin grant not duplicated');
    $db->rollBack();
    echo json_encode(['result'=>'PASS','checks'=>$checks,'persistent_database_writes'=>0]).PHP_EOL;
} catch (Throwable $error) {
    if ($db instanceof PDO && $db->inTransaction()) $db->rollBack();
    // Avoid logging configured database details on connection errors.
    fwrite(STDERR, $error instanceof PDOException ? 'Migration test database error: '.$error->getCode().PHP_EOL : $error->getMessage().PHP_EOL);
    exit(1);
}
