BEGIN;
SET LOCAL search_path TO somi, public;

-- Keep hidden text out of ordinary comment projections. Never copy it to audit_logs.
ALTER TABLE order_reviews ADD COLUMN IF NOT EXISTS hidden_comment TEXT;

INSERT INTO permissions (permission_code, description)
VALUES ('review.moderate', 'Hide or restore order review comments without changing ratings.')
ON CONFLICT (permission_code) DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r CROSS JOIN permissions p
WHERE r.role_code = 'ADMIN' AND p.permission_code = 'review.moderate'
ON CONFLICT DO NOTHING;

COMMIT;
