-- Each connection has its own client (the app at its provider), so a provider can be reached
-- through several apps: the provider's one client is copied into its oauth2 connections, then
-- the providers keep only the confirmed definition.
ALTER TABLE credentials ADD COLUMN client_id TEXT;
ALTER TABLE credentials ADD COLUMN client_secret_sealed TEXT;

UPDATE credentials c
SET client_id = p.client_id, client_secret_sealed = p.client_secret_sealed
FROM providers p
WHERE p.key = c.provider AND c.kind = 'oauth2';

ALTER TABLE providers DROP COLUMN client_id;
ALTER TABLE providers DROP COLUMN client_secret_sealed;
ALTER TABLE providers DROP COLUMN client_set_at;
