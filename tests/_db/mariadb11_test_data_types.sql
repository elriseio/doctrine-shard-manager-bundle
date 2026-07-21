CREATE TABLE IF NOT EXISTS bench_users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tenant_id BIGINT NOT NULL,
    email VARCHAR(255) NOT NULL,
    profile JSON NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_tenant (tenant_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bench_orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    total DECIMAL(18, 2) NOT NULL,
    payload JSON NULL,
    created_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    KEY idx_orders_user (user_id),
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id) REFERENCES bench_users (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bench_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id BIGINT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NULL,
    event_type VARCHAR(64) NOT NULL,
    payload JSON NULL,
    occurred_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (id),
    KEY idx_events_user (user_id),
    KEY idx_events_order (order_id),
    KEY idx_events_type (event_type),
    CONSTRAINT fk_events_user FOREIGN KEY (user_id) REFERENCES bench_users (id),
    CONSTRAINT fk_events_order FOREIGN KEY (order_id) REFERENCES bench_orders (id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bench_shard_routing (
    routing_key VARCHAR(191) NOT NULL,
    tenant_id BIGINT NOT NULL,
    shard_id SMALLINT UNSIGNED NOT NULL,
    metadata JSON NULL,
    updated_at DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (routing_key),
    KEY idx_shard_routing_tenant (tenant_id),
    KEY idx_shard_routing_shard (shard_id)
) ENGINE=InnoDB;
