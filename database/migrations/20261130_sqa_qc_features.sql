BEGIN;
SET LOCAL search_path TO somi, public;

CREATE TABLE IF NOT EXISTS vouchers (
    voucher_id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    code VARCHAR(40) NOT NULL UNIQUE
        CHECK (code = upper(code) AND code ~ '^[A-Z0-9_-]+$'),
    title VARCHAR(120) NOT NULL,
    currency_code CHAR(3) NOT NULL CHECK (currency_code IN ('VND', 'USD')),
    discount_type VARCHAR(10) NOT NULL
        CHECK (discount_type IN ('FIXED', 'PERCENT')),
    discount_value BIGINT NOT NULL CHECK (discount_value > 0),
    min_order_minor BIGINT NOT NULL DEFAULT 0 CHECK (min_order_minor >= 0),
    max_discount_minor BIGINT CHECK (max_discount_minor IS NULL OR max_discount_minor > 0),
    usage_limit INTEGER CHECK (usage_limit IS NULL OR usage_limit > 0),
    per_customer_limit INTEGER NOT NULL DEFAULT 1 CHECK (per_customer_limit > 0),
    starts_at TIMESTAMPTZ NOT NULL,
    ends_at TIMESTAMPTZ NOT NULL,
    active BOOLEAN NOT NULL DEFAULT FALSE,
    created_by BIGINT REFERENCES users(user_id) ON DELETE SET NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    CHECK (ends_at > starts_at),
    CHECK (discount_type <> 'PERCENT' OR discount_value <= 10000)
);

CREATE INDEX IF NOT EXISTS ix_vouchers_active_period
    ON vouchers(active, starts_at, ends_at);

CREATE TABLE IF NOT EXISTS voucher_redemptions (
    redemption_id BIGINT GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
    voucher_id BIGINT NOT NULL REFERENCES vouchers(voucher_id) ON DELETE RESTRICT,
    customer_id BIGINT NOT NULL REFERENCES customer_profiles(user_id) ON DELETE RESTRICT,
    order_id BIGINT NOT NULL UNIQUE REFERENCES orders(order_id) ON DELETE RESTRICT,
    discount_minor BIGINT NOT NULL CHECK (discount_minor >= 0),
    redeemed_at TIMESTAMPTZ NOT NULL DEFAULT now(),
    UNIQUE (voucher_id, customer_id, order_id)
);

CREATE INDEX IF NOT EXISTS ix_voucher_redemptions_customer
    ON voucher_redemptions(voucher_id, customer_id);

ALTER TABLE order_reviews
    ADD COLUMN IF NOT EXISTS tags JSONB NOT NULL DEFAULT '[]'::jsonb;

INSERT INTO permissions (permission_code, description)
VALUES ('promotion.manage', 'Create and manage delivery vouchers.')
ON CONFLICT (permission_code) DO NOTHING;

INSERT INTO role_permissions (role_id, permission_id)
SELECT r.role_id, p.permission_id
FROM roles r CROSS JOIN permissions p
WHERE r.role_code = 'ADMIN'
  AND p.permission_code = 'promotion.manage'
ON CONFLICT DO NOTHING;

COMMIT;
