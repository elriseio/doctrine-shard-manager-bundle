-- itests MariaDB 10.11 schema (Wave IT / DE-023)
-- Apply via: bash itests/bin/migrate-up.sh
-- Idempotent: every CREATE uses IF NOT EXISTS, safe to replay.
--
-- Schema mirrors mysql.sql verbatim — MariaDB 10.11 is wire-compatible with
-- MySQL 8.4 for the subset used here (ENGINE=InnoDB, JSON, TINYINT, DATETIME).
-- A separate file is kept so that future per-vendor divergences have an obvious
-- landing site; do not collapse the two via symlink without revisiting the
-- CI matrix.

CREATE TABLE IF NOT EXISTS bench_itests_users (
    id BIGINT NOT NULL AUTO_INCREMENT,
    tenant_id INT NOT NULL,
    email VARCHAR(255) NOT NULL,
    display_name VARCHAR(120) NOT NULL,
    status TINYINT NOT NULL,
    payload JSON NULL,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_users_tenant (tenant_id),
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bench_itests_orders (
    id BIGINT NOT NULL AUTO_INCREMENT,
    user_id BIGINT NOT NULL,
    sku VARCHAR(64) NOT NULL,
    quantity INT NOT NULL,
    amount_cents INT NOT NULL,
    status TINYINT NOT NULL,
    placed_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_orders_user (user_id),
    KEY idx_orders_sku (sku),
    CONSTRAINT fk_orders_user FOREIGN KEY (user_id)
        REFERENCES bench_itests_users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bench_itests_events (
    id BIGINT NOT NULL AUTO_INCREMENT,
    order_id BIGINT NOT NULL,
    event_type VARCHAR(32) NOT NULL,
    event_data JSON NULL,
    occurred_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_events_order (order_id),
    KEY idx_events_type (event_type),
    CONSTRAINT fk_events_order FOREIGN KEY (order_id)
        REFERENCES bench_itests_orders (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bench_itests_shard_routing (
    id BIGINT NOT NULL AUTO_INCREMENT,
    entity_class VARCHAR(255) NOT NULL,
    shard_id VARCHAR(64) NOT NULL,
    key_value VARCHAR(255) NOT NULL,
    routed_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY idx_routing_class (entity_class),
    KEY idx_routing_shard (shard_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- TRUNCATE bench_itests_events, bench_itests_orders, bench_itests_users, bench_itests_shard_routing;