# connections

The [personal-hub](https://github.com/tkotosz/personal-hub) platform service that keeps the
credentials services need for outside services (Strava, Ride with GPS, Google Drive, API keys).
The owner connects an outside account once, in the admin app, and grants the connection to the
services that may use it; a service asks connections for a current token when it calls the
outside service. Its contract is personal-hub's `contract/connections.md`. Built with the
[Turnout](https://turnout.readthedocs.io/) framework.

- **Providers** come from the services' `connections.yaml` files, which personal-hub collects into
  a catalog (`var/connections/catalog.json`, mounted at `/catalog`). connections keeps the
  definition the owner confirmed (the provider's first connection confirms it) and uses that
  one; a changed definition waits for the owner's confirmation.
- **Kinds:** `oauth2` (authorization code with PKCE when the provider uses it, or client
  credentials; connections refreshes) and `fields` (values the owner types, with an optional
  expiry, and an optional `apply` that gives the ready header or query value).
- **Connections** are named, each self-contained: its provider, its own client (the app at an
  oauth2 provider: two connections may use the same app or different ones), its scopes and its
  tokens or values. They are granted to services, at most one per service and provider; a grant
  needs the scopes the service lists.
- **Services ask** at `GET /connections/<provider>/credential` with their `SERVICE_TOKEN`; an
  access token expiring within 5 minutes is refreshed first, one refresh at a time (a row lock).
- **Admin GraphQL** at `/graphql/admin` (`schema/admin.graphql`), for the owner only: the status
  (no secret is ever in it), connections with their clients, connects, grants.
- **Tools for Claude** (`mcp-tools/admin.graphql`): `connections_status`, read only.
- **Reminders** through the notifier 14 and 2 days before a known expiry, and once when a
  connection turns failing; `connections.connection.*` and `connections.grant.*` events.
- Every secret is sealed (libsodium secretbox, `CONNECTIONS_ENCRYPTION_KEY`); no request to a
  provider and no answer from one is logged. Nothing is ever revoked at a provider (a revoke
  there ends every authorization of the app for the account).
- `GET /health`, `GET /metrics` (`connections_…`; `connections_grant_failing` says for each service
  and provider whether the connection granted fails), JSON logs (`runId` beside `traceId` on the
  line of a step that threw), traces with a span for every Turnout run and stage
  (`tkotosz/turnout-opentelemetry`), migrations in `connections-migrate`, as every personal-hub
  service.
- **Failed runs** kept to replay: see below.

## Running it

It runs as part of personal-hub's platform (its core `compose.yaml`, the pinned image).

```sh
make test      # Behat and PHPUnit against a PostgreSQL of its own (no platform needed)
make lint      # PHPStan (level max, the layers) and PHPCS
make image     # the release image, tkotosz/personal-hub-connections:<VERSION>, built locally
make dev       # this checkout's build in personal-hub's running platform (../personal-hub)
make dev-stop  # back to the pinned image
```

In personal-hub, `make contract-verify` checks it with the other services, and its end-to-end
check (`tests/e2e/connections.test.mjs`) connects a stand-in provider and asks for a credential.

## Settings

From personal-hub's `bin/platform-services` (`var/platform-services/connections.env`) and
`compose.yaml`: `DATABASE_URL`, `MESSAGE_BROKER_URL`, `SERVICE_TOKEN_SECRET` (to check callers),
`CONNECTIONS_ENCRYPTION_KEY` (32 bytes, base64; made once), `CONNECTIONS_CALLBACK_URL`
(`https://admin.<domain>/connections/callback`), `CONNECTIONS_CATALOG` (default
`/catalog/catalog.json`), `CONNECTIONS_ALLOW_HTTP=true` only for local stand-in providers.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver, the credential
endpoint or the reminders) is kept as a file in `var/traces/`, on the volume `connections-traces`
(personal-hub's `compose.yaml`, on all three containers; it lasts across deploys). Only the failed
runs, without values (secrets and data never go in them): what ran, on which rail, how long, and
what threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`); so does its span in
the monitoring (`turnout.run_id`). The run's file is `var/traces/<pipeline>/<runId>.json`, its
pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from the server (personal-hub's
`bin/run-fetch connections <run id>` copies them into its `var/runs/connections/`), then, here, on
the host:

```sh
vendor/bin/turnout view --traces ../personal-hub/var/runs/connections  # on boards, in the browser
vendor/bin/turnout run <run id> --traces ../personal-hub/var/runs/connections   # as text
```

Locally the runs stay in the local platform's volume: in personal-hub, `docker compose exec
connections vendor/bin/turnout runs --failed`.

## Testing

- `features/`: the business rules, one feature per use case (Behat, the in-memory store and
  catalog, a stand-in provider and a clock the scenario sets).
- `tests/Unit/`: provider definitions, the caller check, the sealer, the HTTP token client.
- `tests/Ports/`: the GraphQL endpoint and the credential endpoint.
- `tests/Contract/`: the in-memory and PostgreSQL stores, the same cases (and no secret in the clear).
- `tests/EndToEnd/`: the booted service: the owner connects and grants, a service gets its token.
- `tests/Architecture/`: the layers (phpat, in PHPStan) and the conventions (every context listed
  in `behat.php`, every endpoint in `Api`, every command in `Cli`).
