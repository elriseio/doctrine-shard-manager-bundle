-- itests PostgreSQL 16 schema (Wave IT / DE-008)
-- Apply via: bash itests/bin/migrate-up.sh
-- Idempotent: every CREATE uses IF NOT EXISTS, safe to replay.

CREATE TABLE IF NOT EXISTS bench_itests_users (
    id BIGSERIAL PRIMARY KEY,
    tenant_id INT NOT NULL,
    email VARCHAR(255) NOT NULL,
    display_name VARCHAR(120) NOT NULL,
    status SMALLINT NOT NULL,
    payload JSONB NULL,
    created_at TIMESTAMPTZ NOT NULL,
    updated_at TIMESTAMPTZ NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_users_tenant ON bench_itests_users (tenant_id);
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_email ON bench_itests_users (email);

CREATE TABLE IF NOT EXISTS bench_itests_orders (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL REFERENCES bench_itests_users (id) ON DELETE CASCADE,
    sku VARCHAR(64) NOT NULL,
    quantity INT NOT NULL,
    amount_cents INT NOT NULL,
    status SMALLINT NOT NULL,
    placed_at TIMESTAMPTZ NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_orders_user ON bench_itests_orders (user_id);
CREATE INDEX IF NOT EXISTS idx_orders_sku ON bench_itests_orders (sku);

CREATE TABLE IF NOT EXISTS bench_itests_events (
    id BIGSERIAL PRIMARY KEY,
    order_id BIGINT NOT NULL REFERENCES bench_itests_orders (id) ON DELETE CASCADE,
    event_type VARCHAR(32) NOT NULL,
    event_data JSONB NULL,
    occurred_at TIMESTAMPTZ NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_events_order ON bench_itests_events (order_id);
CREATE INDEX IF NOT EXISTS idx_events_type ON bench_itests_events (event_type);

CREATE TABLE IF NOT EXISTS bench_itests_shard_routing (
    id BIGSERIAL PRIMARY KEY,
    entity_class VARCHAR(255) NOT NULL,
    shard_id VARCHAR(64) NOT NULL,
    key_value VARCHAR(255) NOT NULL,
    routed_at TIMESTAMPTZ NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_routing_class ON bench_itests_shard_routing (entity_class);
CREATE INDEX IF NOT EXISTS idx_routing_shard ON bench_itests_shard_routing (shard_id);

-- TRUNCATE bench_itests_events, bench_itests_orders, bench_itests_users, bench_itests_shard_routing RESTART IDENTITY CASCADE;