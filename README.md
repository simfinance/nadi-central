# NADI Central

> **Authoritative architecture:** [NADI Technical Decision v1.0](docs/NADI-TECHNICAL-DECISION-v1.0.md). It governs the roles, direct telemetry paths, approval model, installation, and intentionally simple security baseline across all three repositories.

NADI Central is the control plane and monitoring destination for NADI Agent Core and NADI Laravel Agent.

## Responsibilities

- Register Agent Core and Laravel Agent/application producers.
- Let Central administrators approve, suspend, deactivate, or reject each producer and application scope.
- Publish lightweight approval and monitoring state to each producer.
- Receive Agent Core host/server, Nginx, service, and server-log matrices directly.
- Receive Laravel Agent application, PHP/Laravel, database, queue, scheduler, event, and application-log matrices directly.
- Validate producer registration, ownership, approval, activation, payload shape, and stream scope.
- Store, correlate, analyze, and display telemetry.
- Forward accepted metrics and logs to configured observability backends.

## Data flow

Both agents initiate their own outbound HTTPS connections to Central. Agent Core is not a relay for Laravel Agent. Central receives and authorizes the two telemetry sources independently.

## Installation and approval

The supported Laravel installation entry point is:

```bash
composer require nadi/laravel-agent
php artisan nadi:install
```

Installation registers the producer(s) in a pending state. A Central administrator must approve the Agent Core and the relevant Laravel application scopes before telemetry is accepted.

## Agent-facing API

The current API contracts and telemetry stream definitions are documented in:

- [Telemetry ingestion contract](docs/api/telemetry-ingestion-security-contract-v1.1.md)
- [Telemetry stream matrix](docs/api/telemetry-stream-matrix-v1.0.md)

The ingestion contract is governed by the authoritative technical decision. No enrollment token, per-agent bearer credential, Ed25519 signature, or signed Activation Grant is required. HTTPS/TLS, public producer identification, Central approval, and ordinary payload validation are the intended baseline.
