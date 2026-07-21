CREATE TABLE IF NOT EXISTS bench_users (
    id BIGSERIAL PRIMARY KEY,
    tenant_id BIGINT NOT NULL,
    email VARCHAR(255) NOT NULL,
    profile JSONB NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_users_email UNIQUE (email)
);

CREATE INDEX IF NOT EXISTS idx_users_tenant ON bench_users (tenant_id);

CREATE TABLE IF NOT EXISTS bench_orders (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL,
    total NUMERIC(18, 2) NOT NULL,
    payload JSONB NULL,
    created_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES bench_users (id)
);

CREATE INDEX IF NOT EXISTS idx_orders_user ON bench_orders (user_id);

CREATE TABLE IF NOT EXISTS bench_events (
    id BIGSERIAL PRIMARY KEY,
    user_id BIGINT NOT NULL,
    order_id BIGINT NULL,
    event_type VARCHAR(64) NOT NULL,
    payload JSONB NULL,
    occurred_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_events_user FOREIGN KEY (user_id) REFERENCES bench_users (id),
    CONSTRAINT fk_events_order FOREIGN KEY (order_id) REFERENCES bench_orders (id)
);

CREATE INDEX IF NOT EXISTS idx_events_user ON bench_events (user_id);
CREATE INDEX IF NOT EXISTS idx_events_order ON bench_events (order_id);
CREATE INDEX IF NOT EXISTS idx_events_type ON bench_events (event_type);

CREATE TABLE IF NOT EXISTS bench_shard_routing (
    routing_key VARCHAR(191) PRIMARY KEY,
    tenant_id BIGINT NOT NULL,
    shard_id SMALLINT NOT NULL,
    metadata JSONB NULL,
    updated_at TIMESTAMPTZ NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_shard_routing_tenant ON bench_shard_routing (tenant_id);
CREATE INDEX IF NOT EXISTS idx_shard_routing_shard ON bench_shard_routing (shard_id);
