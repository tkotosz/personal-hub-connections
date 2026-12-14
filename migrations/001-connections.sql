-- Providers (the definition the owner confirmed, the client), connections (credentials), the
-- grants of connections to services, the connects waiting for the provider's callback, and the
-- event outbox (tkotosz/cloudevents-outbox, Pdo\). Every secret column holds a sealed value
-- (libsodium secretbox, CONNECTIONS_ENCRYPTION_KEY), never the secret.
CREATE TABLE providers (
    key TEXT PRIMARY KEY,
    definition JSONB,
    client_id TEXT,
    client_secret_sealed TEXT,
    client_set_at TIMESTAMPTZ
);

CREATE TABLE credentials (
    id uuid PRIMARY KEY,
    provider TEXT NOT NULL,
    name TEXT NOT NULL,
    kind TEXT NOT NULL,
    scopes JSONB NOT NULL,
    granted_scopes JSONB NOT NULL DEFAULT '[]',
    account TEXT,
    status TEXT NOT NULL,
    expires_at TIMESTAMPTZ,
    plain_fields JSONB NOT NULL DEFAULT '{}',
    secret_fields_set JSONB NOT NULL DEFAULT '[]',
    secret_fields_sealed TEXT,
    access_token_sealed TEXT,
    refresh_token_sealed TEXT,
    token_expires_at TIMESTAMPTZ,
    created_at TIMESTAMPTZ NOT NULL,
    connected_at TIMESTAMPTZ,
    last_used_at TIMESTAMPTZ,
    last_error TEXT,
    -- the last expiry reminder: for which expiry, and at which step (14 or 2 days)
    reminded_for TIMESTAMPTZ,
    reminded_days INT
);

CREATE TABLE grants (
    service TEXT NOT NULL,
    provider TEXT NOT NULL,
    credential_id uuid NOT NULL REFERENCES credentials (id) ON DELETE CASCADE,
    PRIMARY KEY (service, provider)
);

CREATE TABLE pending_connects (
    state_hash TEXT PRIMARY KEY,
    credential_id uuid NOT NULL REFERENCES credentials (id) ON DELETE CASCADE,
    code_verifier_sealed TEXT,
    expires_at TIMESTAMPTZ NOT NULL
);

CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);
