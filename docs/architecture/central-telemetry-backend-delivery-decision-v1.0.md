# NADI Central Telemetry Backend Delivery — Architecture Record v1.0

**Status:** Central implementation merged; non-production acceptance and owner decisions remain open  
**Last reviewed:** 1 December 2026  
**Repository:** `simfinance/nadi-central`  
**Source baseline:** `main` at `fcf00fbbf2a48616d77b828a30082dec0d93e188` before documentation-only updates  
**Safety:** This record does not authorize production deployment, log enablement, or infrastructure changes.

## 1. Purpose and storage boundaries

This record describes the Central-side telemetry delivery architecture and distinguishes implemented repository behavior from remaining operational acceptance.

- Metrics: Central persists accepted telemetry and delivers mapped metric samples through Prometheus Remote Write; the protected scrape endpoint remains a separate current-state/exporter-health path.
- Logs: Central supports Loki Push API delivery for the approved supported log streams. Log ingestion remains disabled by default.
- Events: event records remain in Central's MySQL telemetry/event path unless a separately approved event store is selected.
- Alerts: Prometheus alert rules and the Central Alertmanager webhook integration provide the alerting path; target environment delivery remains to be accepted.
- Audit and approval history: MySQL, excluded from telemetry cleanup.
- Retention: a single approved policy taxonomy must govern MySQL, Prometheus TSDB and Loki retention. Numeric production values remain an owner decision.

## 2. Implemented Central behavior

The following implementation is present in Central main after PRs #1, #16, #17, #19 and #21:

1. The Agent telemetry endpoint authenticates the Agent, validates the batch, authorizes and sanitizes records, and invokes the telemetry ingestion service.
2. The ingestion service persists the batch, idempotency state, stream metadata, sequence watermarks/gaps, and telemetry records/events in MySQL.
3. Required backend outbox rows are created in the same transaction as accepted telemetry. Agent acceptance is returned only after the transaction commits.
4. Backend delivery is asynchronous and independent from the Agent-facing ingestion response.
5. Prometheus Remote Write uses a protobuf WriteRequest with Snappy block compression and explicit metric field mappings.
6. Loki Push API delivery supports only `nginx_error_logs` and `application_logs`, with restricted low-cardinality labels and Central-side redaction.
7. The shared dispatcher provides lease-based claims, stale lease recovery, bounded retry, guarded acknowledgement/failure updates and quarantine.
8. The protected `GET /api/internal/prometheus/metrics` endpoint remains a current-state scrape/exporter path. It is not the durable historical replay mechanism.
9. Central backend mappings include `server_metrics`, `application_metrics`, `database_metrics`, `queue_metrics` and `scheduler_metrics`, with fixed field allowlists.
10. The outbox health command exposes sanitized counts grouped by backend and delivery state.
11. The legacy batch cleanup path guards batches still referenced by outbox delivery records.
12. Central log ingestion remains disabled by default through `NADI_TELEMETRY_LOGS_ENABLED=false`.

These are source-level implementation facts. They do not prove a complete live Agent → Central → MySQL/outbox → Prometheus/Loki trial or production readiness.

## 3. Acknowledgement boundary and delivery semantics

The Agent-facing HTTP 200 `accepted` response means Central has durably committed the accepted batch/idempotency state and required enabled-backend outbox rows in the same MySQL transaction.

It does **not** mean Prometheus or Loki has already confirmed delivery.

The Agent may retire its corresponding local spool item only after receiving the successful Central acknowledgement. If the MySQL transaction fails, Central must not return a successful acceptance response.

Backend workers operate asynchronously. A backend outage must not roll back an already committed Agent batch; pending delivery remains durable and observable.

Delivery is **at-least-once**, not exactly-once. A backend may accept a request while Central loses the response or the worker lease expires, causing a retry. Operators and consumers must not assume exactly-once backend semantics.

## 4. Prometheus paths

### 4.1 Protected current-state scrape

The protected endpoint:

`GET /api/internal/prometheus/metrics`

continues to expose bounded Prometheus text exposition from the latest authorized Central telemetry state. It is intended for current-state monitoring and exporter health. It is not a replay queue for every accepted Agent sample.

The exporter rechecks current authorization before exposing scoped data. Suspended, revoked, expired or otherwise unauthorized scopes must not continue to appear as authorized active samples.

### 4.2 Durable Remote Write

The outbox worker delivers accepted mapped metric records through Prometheus Remote Write v1. The adapter uses protobuf WriteRequest, Snappy block compression, explicit field mappings, stable identity labels and source observation timestamps.

Current Central stream mappings include:

- `server_metrics`;
- `application_metrics`;
- `database_metrics`;
- `queue_metrics`;
- `scheduler_metrics`.

Database probe mapping includes the five baseline metric families defined by the Master Architecture. Queue and scheduler mappings are Central-side mappings only; they do not prove that a particular Agent/Bridge build produces valid records.

**Required non-production acceptance:**
- Use a real Prometheus Remote Write receiver with approved internal networking, authentication and TLS.
- Verify Agent-generated samples can be queried after Central ingestion and outbox delivery.
- Verify source observation timestamp fidelity, identity labels, and absence of sensitive/high-cardinality labels.
- Exercise duplicate retry, out-of-order timestamps, receiver outage, worker interruption, lease expiry/recovery and quarantine.
- Verify the scrape endpoint's authorization behavior after suspend, revoke, expiry and capability changes.

CI receiver integration is not a substitute for this actual Agent-to-Central acceptance.

## 5. Loki Push API and log safety

The Central Loki adapter uses the Loki Push API and currently supports only:

- `nginx_error_logs`;
- `application_logs`.

The adapter restricts labels to stable low-cardinality identity fields and applies Central-side redaction. The Agent must also redact sensitive values before data leaves the client server.

`NADI_TELEMETRY_LOGS_ENABLED=false` must remain the default until:
- the actual Agent log producer and its redaction behavior are verified;
- endpoint, tenant/authentication and TLS arrangements are approved;
- real non-production Loki readback confirms event timestamps, labels and structured metadata;
- outage/retry/recovery, duplicate delivery and quarantine are tested;
- Loki retention/compactor behavior is approved and tested; and
- the owner explicitly approves any enablement.

The presence of the adapter and CI receiver integration does not authorize production log ingestion.

## 6. Retry, leases, quarantine and operator visibility

The Central dispatcher uses delivery states including pending, processing, retry-wait, delivered and quarantined. It claims rows with leases, recovers stale processing leases, applies bounded retry budgets and guards acknowledgement/failure updates against stale lease ownership.

Operators should inspect:
- pending/retry counts grouped by backend;
- oldest pending/retry age;
- processing leases older than the configured lease duration;
- retry attempt distribution;
- quarantined count and sanitized last error/status;
- backend delivery latency and last successful delivery.

Use:

```sh
php artisan nadi:telemetry-outbox:health
```

Do not expose payload JSON, log messages, tokens, tenant identifiers or backend credentials in health output. Do not manually edit outbox rows to mark delivery successful.

## 7. Retention and cleanup

The outbox dependency guard protects telemetry batches still referenced by delivery evidence from the legacy batch cleanup path. This is a safety measure, not a final retention policy.

The repository contains multiple MySQL cleanup implementations with different cutoff semantics. One authoritative cleanup service, dependency ordering and cutoff taxonomy remain unresolved.

Before production:
- approve retention classes and numeric values for metrics, logs, events, outbox payload/delivery history, idempotency, sequence gaps, alerts, notification logs and audit history;
- map metrics retention to Prometheus TSDB and logs retention to Loki compactor;
- prove pending, processing and retryable outbox deliveries cannot lose their referenced batch;
- preserve audit/approval history outside telemetry cleanup;
- preserve idempotency/replay protection for at least the maximum Agent retry horizon; and
- test cleanup and backup/restore using production-like data.

Do not enable a new cleanup schedule or replace the existing scheduled cleanup until the authoritative path and all cutoffs are approved and tested. Do not use destructive schema reset commands.

## 8. Decisions and compatibility items still open

1. **Wire format:** The written Agent Side Monitoring Specification describes JSONL+gzip, while the inspected Agent sender and Central ingestion implementation use a JSON batch envelope with `Content-Type: application/json`. Resolve this through an approved, versioned contract and compatibility matrix; do not silently change either side.
2. **Retention:** Numeric values and the authoritative MySQL cleanup implementation remain owner decisions.
3. **Prometheus receiver:** Confirm target receiver version, Remote Write enablement, internal URL, TLS and authentication.
4. **Loki receiver:** Confirm target version, internal URL, tenant/authentication, TLS and retention/compactor configuration before any log phase.
5. **Queue/scheduler producers:** Confirm actual producer support and exact Agent/Bridge compatibility before relying on those metrics.
6. **Operational alerts:** Verify target Prometheus rules, Alertmanager routes, receiver credentials and actual notification delivery.
7. **Agent activation:** Verify the actual Agent binary against Central's Ed25519 grant, pinned trust anchor, identity/capability checks and acknowledgement lifecycle.
8. **Command delivery:** Central exposes command acknowledgement handling, but the complete Agent receipt/acknowledgement/retry/expiry lifecycle must be proven before operational commands are used.

## 9. Non-production acceptance sequence

1. Provision a disposable non-production Central environment and approved MySQL baseline.
2. Run the migration chain and verify schema compatibility.
3. Enroll the actual Agent and register the intended application.
4. Manually approve the application and issue a scoped Ed25519 Activation Grant.
5. Verify the actual Agent validates the grant and successfully acknowledges it.
6. Confirm no operational probe or telemetry runs before valid activation.
7. Send server, application and database metrics; verify durable Central acceptance and outbox creation.
8. Verify Prometheus Remote Write readback and source timestamp fidelity.
9. Verify queue/scheduler records only if the actual producer supports them.
10. Exercise duplicate batch replay, sequence gaps, Central/backend outage, retry, worker termination, lease expiry/recovery and quarantine.
11. Test suspend/revoke and prove affected telemetry stops while other approved applications remain isolated.
12. Run the Loki phase only after separate log acceptance and explicit approval.
13. Verify retention, backup/restore, alert delivery and operator runbooks.
14. Record commit SHAs, timestamps, non-secret configuration hashes, inputs and PASS/FAIL/NOT TESTED results.

## 10. Explicit non-actions

- No production server, database, Prometheus or Loki endpoint was accessed or changed.
- No production migration, key generation, deployment or service restart was executed.
- No Agent or Laravel Bridge repository was modified as part of this Central work.
- No log ingestion flag was enabled.
- No production readiness claim is made by this document.
