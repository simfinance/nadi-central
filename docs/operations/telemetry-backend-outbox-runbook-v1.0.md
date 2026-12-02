# NADI Central Telemetry Backend Outbox Runbook v1.0

**Status:** Draft — non-production acceptance required  
**Last reviewed:** 2 December 2026  
**Scope:** MySQL durable outbox, Prometheus Remote Write v1 and Loki Push API  
**Source baseline:** Central `main` at `9d8d4ce589547e718d323b4a8ee5e97007f8888b`  
**Safety:** This document does not authorize production changes.

## 1. Architecture and acknowledgement boundary

The Agent v1 request remains a JSON batch envelope. Central authenticates the Agent, validates the activation/capability scope, stores the batch/idempotency state and creates the required outbox row for each enabled backend with mapped records in the same MySQL transaction.

HTTP 200 is allowed only after that transaction commits successfully. Backend delivery occurs later in independent workers. Backend unavailability must not roll back an already-acknowledged Agent batch; it must remain visible as pending/retry state until delivered or quarantined.

The existing protected Prometheus scrape endpoint remains available for current-state monitoring. It is not the historical replay mechanism. Prometheus Remote Write uses the durable outbox path.

## 2. Backend worker processes

Run one supervised process per backend. Use the deployment's approved service manager and a dedicated least-privilege Central runtime identity. Do not run as root.

Prometheus worker:

```sh
php artisan nadi:telemetry-outbox:deliver prometheus --limit=25 --sleep=5
```

Loki worker (keep disabled until Loki acceptance and explicit enablement):

```sh
php artisan nadi:telemetry-outbox:deliver loki --limit=25 --sleep=5
```

A one-shot invocation can be used for controlled diagnosis:

```sh
php artisan nadi:telemetry-outbox:deliver prometheus --limit=25 --no-interaction
```

Do not start duplicate uncontrolled worker fleets. Worker count and concurrency must be load-tested against MySQL lock behavior, backend rate limits and the lease duration. HTTP timeout must be shorter than the lease; otherwise a slow backend response can outlive the lease and cause a safe duplicate delivery after recovery.

The worker is at-least-once. A remote backend may accept a write while the worker loses the response or lease. Retries can therefore repeat delivery. Do not promise exactly-once backend semantics.

## 3. Delivery states and recovery

| State | Meaning | Operator response |
|---|---|---|
| pending | Newly committed delivery | Wait for worker |
| processing | A worker owns an unexpired lease | Check worker process and lease age |
| retry_wait | Transient failure scheduled for retry | Check backend connectivity and retry age |
| delivered | Backend returned successful HTTP status and lease acknowledgement committed | No action |
| quarantined | Permanent error, exhausted attempts or retry age | Inspect safe error code/status, correct root cause, then use approved replay procedure |

Lease recovery must clear stale ownership, retry only while attempt and age budgets permit, and quarantine exhausted deliveries. A stale lease token must never acknowledge or mutate a delivery after lease expiry.

Never edit outbox rows manually to mark delivery successful. Any replay/requeue tool must be audited and must preserve original batch/backend idempotency evidence.

## 4. Health inspection

Run:

```sh
php artisan nadi:telemetry-outbox:health
```

This reports counts grouped by backend and delivery state. Also inspect:
- oldest pending/retry delivery age;
- processing leases older than configured lease duration;
- retry attempt distribution;
- quarantined delivery count and last safe HTTP/error code;
- Prometheus Remote Write and Loki HTTP error rates;
- time from outbox creation to backend acknowledgement.

Do not expose payload JSON, log messages, tokens, tenant identifiers or backend credentials in health output.

The protected current-state Prometheus scrape endpoint remains:

```
GET /api/internal/prometheus/metrics
```

It requires the existing dedicated Bearer token. Keep the endpoint and scrape backend separate from Remote Write configuration.

## 5. Prometheus Remote Write v1

Configure the internal receiver URL in `NADI_PROMETHEUS_REMOTE_WRITE_URL`. The worker appends `/api/v1/write`. Configure authentication only where the receiver/proxy requires it; store token material in the approved secret store, never in Git.

The request uses protobuf WriteRequest, Snappy block compression, `application/x-protobuf`, `Content-Encoding: snappy` and Remote Write version `0.1.0`. Source metric timestamps are taken from `observed_at` and represented in Unix milliseconds. The existing scrape exporter is not replaced.

Only explicit field mappings and low-cardinality identity labels are permitted. Unknown fields and streams without verified collector/capability mappings must not be forwarded. Review every mapping against the actual Agent payload contract before enabling the corresponding collector.

### 5.1 Database baseline metric mapping

The Master Architecture specification defines five database metrics:
- `laravel_db_connection_status`;
- `laravel_db_connection_duration_seconds`;
- `laravel_db_last_success_timestamp`;
- `laravel_db_probe_failures_total`;
- `laravel_db_query_success`.

The backend-worker implementation carries a Central-derived `central_probe_state` snapshot alongside each accepted database probe record in the transactional outbox payload. This is internal delivery metadata; the Agent JSON batch envelope and the persisted Agent record remain unchanged. This implementation is merged into Central main; it is not a claim of production acceptance.

The five baseline mappings are:
- `laravel_db_connection_status`: 1 when the latest persisted probe status is `ok`, otherwise 0;
- `laravel_db_connection_duration_seconds`: persisted latest latency in milliseconds converted to seconds;
- `laravel_db_last_success_timestamp`: Unix timestamp of the latest successful probe; omitted until a successful probe exists;
- `laravel_db_probe_failures_total`: persisted cumulative failure counter;
- `laravel_db_query_success`: 1 when the latest persisted `SELECT 1` probe status is `ok`, otherwise 0.

The connection-status and query-success gauges intentionally use the same source status because the current probe contract exposes one `SELECT 1` result, not two independent outcomes. Each emitted sample uses the persisted latest probe observation timestamp, not the Central ingestion time.

### 5.2 Queue and scheduler metric mapping

Central main includes fixed-field mappings for these application-scoped streams:

| Stream | Input field | Prometheus metric | Type |
|---|---|---|---|
| `queue_metrics` | `pending_jobs` | `nadi_application_queue_pending_jobs` | Gauge |
| `queue_metrics` | `jobs_processed_total` | `nadi_application_queue_jobs_processed_total` | Counter |
| `queue_metrics` | `jobs_failed_total` | `nadi_application_queue_jobs_failed_total` | Counter |
| `scheduler_metrics` | `tasks_finished_total` | `nadi_application_scheduler_tasks_finished_total` | Counter |
| `scheduler_metrics` | `tasks_failed_total` | `nadi_application_scheduler_tasks_failed_total` | Counter |
| `scheduler_metrics` | `status` | `nadi_application_scheduler_heartbeat_observed` | Gauge: 1 for `ok`, otherwise 0 |

The adapter ignores fields outside the fixed mapping and keeps the application identity label. This proves only Central-side enqueue/mapping behavior. It does not prove that a particular Agent/Bridge release produces these records correctly; verify the actual producer and activation capability before relying on these metrics.

The queue/scheduler implementation adds regression tests for outbox enqueue and field mapping. This document does not record a CI pass for the exact queue/scheduler commit because no corresponding workflow run or combined commit status was found during this review.

### 5.3 Non-production acceptance

Non-production acceptance must use a real Prometheus instance started with Remote Write receiver enabled. Verify:
1. an accepted metric sample can be queried;
2. original observation time is preserved to the protocol's millisecond precision;
3. server samples do not acquire application identity labels;
4. application samples include the correct application identity;
5. unknown/high-cardinality/sensitive values are not labels;
6. duplicate retry behavior and out-of-order timestamp behavior are understood;
7. receiver outage results in retry, recovery and eventual delivered/quarantined state.

CI receiver integration is not a substitute for Agent-to-Central-to-MySQL-to-Prometheus acceptance in the target non-production environment.

## 6. Loki Push API

Configure `NADI_LOKI_PUSH_URL` to the internal Loki base URL. The worker appends `/loki/api/v1/push`. Configure optional tenant/auth values through the approved secret store. Do not publish the Loki listener externally.

The default `NADI_TELEMETRY_LOGS_ENABLED=false` must remain false until the non-production log acceptance gate passes and an explicit rollout approval is recorded.

The Central adapter currently supports only `nginx_error_logs` and `application_logs`. Labels are restricted to stable low-cardinality identity fields. Volatile channel/context belongs in structured metadata or the sanitized log line, not Loki labels. Central redaction is applied before push; the Agent must also redact before data leaves the client server.

Non-production acceptance must verify:
1. valid log entries are queryable in Loki;
2. timestamps preserve the source event time in nanoseconds;
3. unsupported log/event streams are not sent;
4. authorization headers, cookies, tokens, passwords and secrets are redacted;
5. label count/cardinality stays within the agreed allowlist;
6. outage/retry/recovery and duplicate delivery are observable;
7. Loki retention removes logs according to the approved policy.

The adapter, outbox path and worker are implemented in Central main, and CI includes a Loki Push receiver integration test. This is not a production enablement or an actual Agent end-to-end acceptance result.

## 7. Retention and deletion safeguards

Retention is a global Central policy with configurable per-data-type values. The global policy is approved; final numeric values remain an explicit owner approval item.

The policy covers:
- Prometheus TSDB metrics retention, configured on Prometheus;
- Loki chunk/index retention and compactor deletion, configured on Loki;
- MySQL telemetry records and HTTP events;
- telemetry outbox payload and delivery-state evidence;
- idempotency keys and batch acknowledgements;
- sequence gaps and Central health snapshots;
- events, alerts and notification logs;
- approval/audit history, which is excluded from telemetry cleanup.

### 7.1 Authoritative cleanup path

The scheduled command `nadi:telemetry-retention-cleanup` runs daily at 02:30 and uses `App\Services\TelemetryRetentionCleanupService`. The compatibility command `nadi:telemetry:prune` delegates to the same service. There is no longer a second cleanup implementation with different timestamp semantics.

### 7.2 Delivery and deletion order

- Telemetry records remain while any associated outbox delivery is pending, processing, or retryable.
- A record becomes eligible only after all associated outbox deliveries are terminal (`delivered` or `quarantined`) and the terminal timestamp is older than the record's configured retention cutoff.
- Outbox cleanup only deletes `delivered` rows with an old `delivered_at` or `quarantined` rows with an old `quarantined_at`. Pending, processing, and retry-wait rows are never eligible.
- Batch cleanup waits until telemetry records, HTTP request events, and outbox references are absent.
- Idempotency keys are deleted only when no matching telemetry record or HTTP event remains.
- Unresolved telemetry gaps and audit/approval history are never deleted by this cleanup.

### 7.3 Agent replay horizon gate

Set `NADI_AGENT_REPLAY_HORIZON_HOURS` only after the maximum Agent retry/replay horizon is defined and approved from the actual Agent contract. Leave it blank while that decision is open.

The Central outbox setting `NADI_TELEMETRY_OUTBOX_MAX_RETRY_AGE_HOURS` controls Central-to-backend delivery retries; it is **not** the Agent-to-Central replay horizon.

Before deleting idempotency keys, batch acknowledgements, or terminal outbox evidence, the cleanup requires:
1. A valid positive `NADI_AGENT_REPLAY_HORIZON_HOURS`.
2. The corresponding `telemetry_record_keys`, `telemetry_batches`, or `telemetry_outbox` retention policy to be at least that many hours (`retention_days × 24`).
3. A terminal delivery timestamp older than the configured outbox retention cutoff for outbox deletion.

If the horizon is missing/invalid or a policy is shorter than the horizon, cleanup reports a `blocked_*` status, logs a warning, and deletes nothing from that protected data type. No default horizon is invented.

Configure `telemetry_outbox` through the Central retention policy page when its approved value is available.

Preview eligible rows without deleting them:

```sh
php artisan nadi:telemetry-retention-cleanup --dry-run
```

Review the per-data-type status, eligible count, and deleted count. The compatibility command `php artisan nadi:telemetry:prune` performs execution and has no dry-run option; do not use it for preflight. Run it only in an approved cleanup window after reviewing the dry-run output and confirming the replay-horizon configuration. Do not use destructive schema reset commands.


## 8. Read-only production Loki audit procedure

This is a read-only audit checklist. Execute only under an approved access session. Do not print environment files, compose secrets, auth headers, tenant credentials or full config contents.

### 8.1 Discover service/container without changing it

```sh
date -Is
hostnamectl
systemctl list-units --type=service --all | grep -i loki || true
docker ps --format '{{.Names}} {{.Image}} {{.Status}} {{.Ports}}' | grep -i loki || true
podman ps --format '{{.Names}} {{.Image}} {{.Status}} {{.Ports}}' | grep -i loki || true
ss -lntup
```

Do not assume a listener is Loki solely from its port number. Confirm process/container image and service identity with the infrastructure owner.

### 8.2 Probe only a confirmed internal endpoint

After identifying the actual private listener, use its verified localhost/internal address:

```sh
curl --fail --silent --show-error http://127.0.0.1:3100/ready
curl --fail --silent --show-error http://127.0.0.1:3100/loki/api/v1/status/buildinfo
```

If the service uses a different port, TLS, reverse proxy or authentication, substitute only the values confirmed by the infrastructure owner. Do not weaken TLS verification or expose the endpoint publicly to make the probe work.

### 8.3 Record evidence

Record only:
- audit timestamp and host;
- service/container name and image/version;
- service active/running state;
- listener binding/address class (loopback/private/public), without credentials;
- readiness result and build-info version;
- storage volume identity and free-space figures;
- whether retention/compactor is configured (record status/values without secret fields);
- TLS and authentication arrangement, without token values;
- backup owner and last verified backup date.

Do not install, restart, reconfigure, migrate data, enable push, change firewall/reverse proxy or write a test log during this audit.

## 9. Conditional installation and staged activation

Only if the read-only audit proves Loki is absent, prepare a separate installation proposal with:
- approved version/image digest;
- internal-only bind address;
- persistent volume and capacity sizing;
- authentication/TLS and firewall review;
- retention/compactor configuration;
- backup/restore procedure;
- resource limits and service supervision;
- rollback procedure.

Installation is a change, not part of the read-only audit. Obtain explicit change-window approval before applying it. Do not deploy on the production host from this runbook alone.

After an approved internal installation or confirmation of an existing instance:
1. test readiness/build info;
2. send synthetic non-sensitive logs only in an isolated non-production tenant;
3. verify query/readback, timestamp, labels, structured metadata and retention;
4. inject service outage and restore it;
5. verify outbox retries, lease recovery and quarantine;
6. verify no logs arrive before valid activation or while logging capability is disabled;
7. run the production read-only audit again and present evidence to the owner.

Enable `NADI_TELEMETRY_LOGS_ENABLED=true` only after all gates pass and explicit owner approval is documented. Use staged rollout: one approved non-production application, then a small explicitly approved pilot, then gradual expansion with health/rollback thresholds. Never enable it implicitly via deployment defaults.

## 10. Stop and rollback conditions

Stop the worker or keep the backend disabled if:
- required stream capability/collector is absent;
- redaction cannot be demonstrated;
- backend auth/TLS verification fails;
- outbox backlog grows without bounded retry progress;
- quarantine rises unexpectedly;
- lease recovery causes repeated duplicates beyond tested behavior;
- disk/retention/backup capacity is not verified;
- Agent HTTP 200 can occur without all required outbox rows committed.

Rollback means stop the relevant worker and disable that backend's delivery configuration while preserving committed outbox rows for investigation. Do not delete telemetry payloads or alter production service state without an approved recovery/change plan.

## 11. Evidence record required before release

Attach to the release PR:
- Central commit SHA and migration test evidence;
- CI job/test results;
- Prometheus Remote Write real receiver test result;
- Loki real Push API test result;
- failure injection and lease/concurrency test result;
- retention and deletion safety test result;
- non-production Agent → Central → MySQL → backend acceptance record;
- read-only production Loki audit report, clearly identifying whether the service exists;
- owner approvals for any production installation or gradual log enablement.

This runbook is not a production-ready declaration. The release remains on hold until every applicable gate has evidence.
