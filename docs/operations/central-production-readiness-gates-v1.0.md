# NADI Central Production Readiness Gates v1.0

**Status:** Not production-approved  
**Last reviewed:** 2 December 2026  
**Source baseline:** `main` at `9d8d4ce589547e718d323b4a8ee5e97007f8888b`  
**Purpose:** Evidence-based release gate for Central deployment

> This document records repository evidence and remaining release gates. It does not authorize production changes.

## 1. Executive status

The current `main` branch includes the Central telemetry transactional outbox, independent Prometheus Remote Write and Loki Push delivery adapters/workers, retry and quarantine handling, lease-guarded acknowledgement/failure updates, and Central-side mappings for server, application, database, queue and scheduler metrics.

The current source baseline is `main` at `9d8d4ce589547e718d323b4a8ee5e97007f8888b`. Central CI run #167 completed successfully for this exact commit: both `php-tests` and `telemetry-backend-integration` passed. The PHP job imported the approved baseline schema, applied all migrations, ran the full automated test suite (including retention replay-horizon and quarantine safety cases), checked Agent Ed25519 compatibility, validated Prometheus alert rules and verified a real Prometheus scrape. The backend integration job verified Prometheus Remote Write and Loki Push against pinned CI receivers. See [Central CI run #167](https://github.com/simfinance/nadi-central/actions/runs/46786491690). The preceding cleanup and command commits also passed CI runs #165 and #166. These CI results do **not** establish a completed Agent-to-Central non-production trial or production readiness.

The current `main` head at the reviewed source baseline is `9d8d4ce589547e718d323b4a8ee5e97007f8888b`. PR #1, #16 and #17 are merged. PR #19 promoted the telemetry delivery work to `main`; PR #21 added a fail-closed release-manifest signing-key fingerprint check. The Central release manifest now declares Agent `0.7.6-rc.1`; this is a manifest declaration, not proof that the complete Agent installation and activation trial has passed.

No production server, database, Prometheus, Loki, Alertmanager, DNS, TLS endpoint, secret store or backup system has been accessed or changed as part of this repository review.

**Release decision: HOLD.** Production deployment must not begin until the applicable non-production acceptance gates in this document have evidence and the production environment has passed an approved read-only preflight.

## 2. Verified repository changes

| Area | Current evidence | Status |
|---|---|---|
| Telemetry ingestion and schema | Telemetry batch/record schema, database probe state and transactional outbox are covered by the Central migration path and CI fresh-MySQL validation | CI evidence available |
| Transactional outbox | Accepted metric records are enqueued for Prometheus in the ingestion transaction; log records are enqueued for Loki only when logs are enabled | Implemented in main |
| Concurrent worker claims | Two-connection MySQL test verifies a worker skips an outbox row locked by another worker | CI #141/#142 evidence recorded in PR #17 |
| Prometheus Remote Write | Protobuf WriteRequest, Snappy block compression, explicit field mapping, stable labels and source observation timestamps | Adapter/worker implemented; CI receiver integration recorded |
| Loki Push | Loki Push API adapter, restricted streams/labels, redaction, structured metadata and source event timestamps | Adapter/worker implemented; CI receiver integration recorded |
| Delivery recovery | Lease claim, stale lease recovery, guarded acknowledgement/failure, bounded retry with jitter and quarantine | Implemented; regression CI evidence recorded |
| Outbox and staging retention | Pending/retryable delivery protects its telemetry records; terminal outbox rows and batch/idempotency cleanup require per-type policy plus an explicit Agent replay horizon | Implemented; CI #165–#167 passed; production horizon/value approval remains open |
| Prometheus scrape exporter | Protected current-state exporter remains separate from Remote Write delivery and rechecks current authorization | PHP and real Prometheus CI evidence recorded |
| Queue/scheduler mapping | Central outbox and Remote Write mappings include `queue_metrics` and `scheduler_metrics` with fixed field allowlists | Present in main; automated tests passed in CI run #163 on the current main head |
| Release manifest signing | Central checks the configured public-key DER SHA-256 fingerprint against the Agent-pinned trust anchor before signing | PR #21 merged; unit tests added |
| Log activation default | `NADI_TELEMETRY_LOGS_ENABLED=false` remains the default | Verified in `.env.example` and config |
| Production infrastructure | Runtime, database schema, TLS, firewall, backup, secret store and backend endpoints have not been verified on the target environment | Not verified |

Relevant merged Central changes include PR #1 (capability enforcement), PR #16 (transactional outbox), PR #17 (backend delivery workers), PR #19 (release promotion) and PR #21 (release-manifest signing-key fingerprint guard). The queue/scheduler mapping is present in main at commit `17d075b77652ebe05e992644ca8e8e6542a4159b`. Subsequent Central CI run #163 passed on current main head `520c9cc8e195eb15fde2ed0e19155fa00fed1fe0`; its PHP automated-test step therefore covers the queue/scheduler changes included in that head.

## 3. Blocking gates

### 3.1 Agent/Central activation interoperability

**Central repository evidence:** Central has Ed25519 Activation Grant signing and the release-manifest signing-key fingerprint guard. CI includes deterministic PHP/Go signature compatibility coverage and PR #21 adds tests for matching, mismatching and malformed release public-key material.

**Still required in non-production:**
- Run the actual Agent binary against a non-production Central instance.
- Verify the Agent's pinned public key and `key_id` match the Central signer.
- Issue a grant, verify it in the Agent, receive a successful Agent acknowledgement, and confirm Central records the expected activation state.
- Verify invalid signature, wrong key ID, expired grant, revoked grant and scope mismatch all fail closed.
- Verify no collector, database probe, operational heartbeat or telemetry runs before valid approval and grant.

The Central manifest declares Agent `0.7.6-rc.1` and pins AMD64/ARM64 artifact checksums. That declaration does not replace verification of the published artifacts, installer, Agent runtime or actual activation acknowledgement. Do not use unsigned CI artifacts for installation.

### 3.2 Agent/Central wire format

The approved Central telemetry backend delivery ADR v1.0 decides that protocol v1 retains the JSON batch envelope with `Content-Type: application/json`, matching the inspected Agent sender and Central receiver.

The JSONL+gzip description in the Agent Side Monitoring Specification is a documentation mismatch, not an unresolved v1 transport decision. Do not silently change either deployed side. A future JSONL+gzip transport requires a separately versioned protocol and compatibility rollout. Actual Agent-binary-to-Central acceptance is still required before production.


### 3.3 Prometheus scrape and Remote Write

Central has a protected scrape endpoint:

`GET /api/internal/prometheus/metrics`

The scrape exporter remains a current-state path. It exposes the latest accepted state per supported stream and is not a historical replay queue.

A separate durable path now exists:
- accepted metric records are written to the transactional outbox in the ingestion transaction;
- the Prometheus worker builds Remote Write v1 protobuf/Snappy requests;
- the worker uses explicit metric-field mappings and stable identity labels;
- source metric timestamps are derived from `observed_at`;
- retry, lease recovery and quarantine preserve pending delivery evidence.

Central mappings currently cover:
- `server_metrics`;
- `application_metrics`;
- `database_metrics`;
- `queue_metrics`;
- `scheduler_metrics`.

CI recorded for PR #17 includes a real Prometheus Remote Write receiver integration test. This is repository-level adapter/worker evidence, not proof of a live Agent-to-Central-to-MySQL-to-Prometheus trial.

**Still required in the target non-production environment:**
- Configure Prometheus Remote Write receiver access over an approved internal/TLS path with secret material outside Git.
- Run the actual Agent and verify server/application/database samples can be queried in Prometheus.
- Verify queue/scheduler samples only when the corresponding Agent/Bridge producer capability is actually available and approved.
- Verify source timestamps, identity labels, duplicate retry behavior and out-of-order timestamp handling.
- Inject receiver outage and recovery; verify outbox state transitions and eventual delivery or quarantine.
- Verify scrape authorization after suspend, revoke, expiry and capability changes.
- Load-test scrape and Remote Write behavior at the expected pilot/fleet scale.

Do not claim exactly-once delivery. The backend worker is at-least-once: a backend may accept a write while Central loses the response or lease, causing a retry.

### 3.4 Loki and logs

The earlier statement that no Loki adapter or durable Loki worker exists is obsolete. Current main contains:
- `LokiPushAdapter` for the Loki Push API;
- a separate Loki outbox delivery path and worker;
- bounded retry, lease recovery and quarantine through the shared dispatcher;
- supported log streams restricted to `nginx_error_logs` and `application_logs`;
- stable low-cardinality labels, redaction and structured metadata.

CI recorded for PR #17 includes a Loki Push receiver integration test.

**Logs remain disabled by default** through `NADI_TELEMETRY_LOGS_ENABLED=false`. The implementation and CI receiver test do not authorize production log ingestion.

Before enabling logs in any environment:
- Verify the actual Agent producer and its redaction behavior.
- Approve Loki URL, authentication, tenant handling and TLS.
- Verify real non-production readback, event timestamp fidelity, labels and structured metadata.
- Inject Loki outage/recovery and verify retry, lease recovery, duplicate behavior and quarantine.
- Approve and test Loki retention/compactor behavior.
- Record explicit owner approval before changing the disabled-by-default setting.

### 3.5 Agent and Laravel Bridge compatibility

Central must not infer Agent or Bridge completion from Central-side stream mappings or manifest metadata.

Central-side enrollment and credential foundations are also present in main: one-use enrollment-token validation, server/Agent/application registration, hashed Agent and application credentials, Agent credential rotation delivery/retrieval/acknowledgement, and Activation Grant issuance/revocation/acknowledgement services. This is source-level evidence only; it does not replace non-production lifecycle acceptance.

The Central capability registry and backend mapping now include queue and scheduler metric streams. Their actual production depends on compatible Agent/Bridge producers, valid activation grants and the corresponding application endpoints. The actual Agent binary, installer, Laravel package, systemd runtime, non-root permissions, multi-application isolation and activation acknowledgement must be verified in a disposable non-production host.

The Central release manifest currently declares Agent `0.7.6-rc.1`. Confirm the published artifact, checksum, signature/trust-anchor behavior and compatibility before using it in a trial. No Agent or Bridge repository changes are part of this Central work.

### 3.6 Runtime and Composer compatibility

The repository declares PHP `^8.3`, while the locked Symfony 8.1 dependency set requires PHP 8.4.1 or newer. CI uses PHP 8.4.28.

Before deployment:
- Verify actual Central PHP-FPM and CLI versions.
- Reconcile Composer platform metadata with the supported runtime.
- Confirm required PHP extensions, including sodium, PDO MySQL, OpenSSL, cURL, intl and mbstring.
- Run `composer check-platform-reqs` on the target release artifact.

No production PHP runtime was inspected.

### 3.7 Database migration and schema drift

CI imported `database/schema/nadi-baseline.sql` and applied the complete migration chain on a fresh MySQL 8.4.13 database, including the outbox migration.

The telemetry/outbox migrations do not reconcile an existing manually-created table with a different schema.

Before any non-production or production migration:
- Verify database vendor/version. CI uses MySQL 8.4.13; migrations use MySQL collation `utf8mb4_0900_ai_ci`. Do not assume MariaDB or an older MySQL-compatible server is supported.
- Capture and review `SHOW CREATE TABLE` for telemetry, probe-state and outbox tables.
- Compare indexes, foreign keys, collations, column types and datetime precision with repository migrations.
- Take and verify a database backup.
- Run migrations on a restored copy first.
- Do not use `migrate:fresh`, `db:wipe` or destructive replacement.

No production schema was inspected.

### 3.8 Retention and recovery

Central now has one authoritative MySQL cleanup implementation: `App\\Services\\TelemetryRetentionCleanupService`, scheduled daily at 02:30 through `nadi:telemetry-retention-cleanup`. The legacy `nadi:telemetry:prune` command delegates to that same service; the former alternate `observed_at` implementation no longer has independent deletion logic.

Deletion safeguards now enforce the approved delivery lifecycle:
- Telemetry records are retained while any associated outbox delivery is pending, processing, or retryable.
- A record is eligible only after every associated delivery is terminal (`delivered` or `quarantined`) and its terminal timestamp is older than the record policy cutoff.
- Outbox cleanup only deletes terminal rows after the configured `telemetry_outbox` retention period measured from `delivered_at` or `quarantined_at`. Pending, processing, and retry-wait rows are never eligible.
- Batch cleanup waits until dependent telemetry records, HTTP events, and outbox rows are absent.
- Idempotency-key, batch-acknowledgement, and terminal-outbox deletion are blocked unless `NADI_AGENT_REPLAY_HORIZON_HOURS` is a valid positive integer and the corresponding per-data-type retention period is at least that long.
- Audit/approval history remains outside telemetry cleanup, and unresolved telemetry gaps remain protected.
- Prometheus TSDB and Loki compactor retention remain backend-specific.

The replay-horizon setting intentionally has no default. The Agent Side Monitoring Specification defines retry/backoff behavior but does not define a maximum Agent replay horizon. The Central outbox's 72-hour backend retry-age setting is not the Agent replay horizon and must not be substituted for it. Until the Agent replay horizon and per-data-type values are explicitly approved, the cleanup reports blocked policies and preserves batch/idempotency/outbox evidence rather than guessing.

Before production:
- Approve the Agent maximum replay horizon and configure `NADI_AGENT_REPLAY_HORIZON_HOURS` accordingly.
- Approve the global per-data-type retention values and verify that key, batch, and outbox values are not shorter than the replay horizon.
- Map metrics retention to Prometheus TSDB and logs retention to Loki compactor.
- Test cleanup, terminal delivery, replay, and backup/restore with production-like data.
- Preserve audit/approval history outside telemetry cleanup.

The global configurable policy is approved; final numeric retention values and the Agent replay horizon remain explicit owner decisions. Do not invent or change them.


### 3.9 Alerts and operator visibility

Central has alert rule files, an Alertmanager webhook path, Prometheus query services and the sanitized `nadi:telemetry-outbox:health` command.

CI syntax validation does not prove the target Prometheus rules are loaded/evaluated or that notifications reach an operator.

Required evidence:
- Target Prometheus rules loaded and evaluated.
- Alertmanager routes and receivers validated.
- Dedicated webhook token configured outside source control.
- Test alert delivered to the intended notification channel.
- Outbox pending/retry/processing/quarantine state and delivery lag visible to operators.
- Operators have a runbook for acknowledgement, triage and recovery.

No alert receiver or notification destination was contacted.

### 3.10 Agent control-command delivery

The Agent Side Monitoring Specification states that marking a command `delivered` before Agent acknowledgement is insufficient to guarantee recoverable delivery. This command channel is separate from the telemetry backend outbox.

Central main exposes `POST /api/v1/nadi/agent/commands/{commandId}/ack`. The endpoint validates Agent ownership, expiry and delivered state, and supports an idempotent acknowledgement replay. The Central endpoint is present; the Agent-side command receipt/ack client and handler have not been verified by this Central review.

Until the complete Agent command receipt/acknowledgement, retry, timeout and expiry lifecycle is implemented and verified:
- Do not use Central commands for production remediation or business-service operations.
- Treat command delivery as at-least-once/repeated delivery, not exactly-once.
- Require idempotent command handlers and explicit expiry before any non-production command test.

## 4. Required non-production acceptance

Run one controlled non-production acceptance with the actual Central release candidate, Agent release candidate, MySQL and Prometheus. Include Loki only after its dedicated log acceptance gate is approved.

1. Provision a disposable test database from the approved baseline and run all migrations.
2. Enroll an Agent and register an application.
3. Approve the application and issue an Ed25519 Activation Grant.
4. Verify the grant with the actual Agent binary and receive a successful acknowledgement.
5. Confirm no operational probe or telemetry is collected/sent before valid activation.
6. Send server metrics and verify Prometheus Remote Write readback.
7. Send application and database probe metrics; verify the five database metric families.
8. Verify queue/scheduler records only when actual producer support is present.
9. Suspend one application and verify its telemetry stops while another approved application on the same Agent continues.
10. Revoke a grant and verify data-plane authorization fails closed.
11. Exercise duplicate batch replay, sequence gap, Central/backend outage, retry, worker termination, lease expiry/recovery and quarantine.
12. For the approved log phase, send redacted supported log streams and verify Loki readback, labels, structured metadata, outage/recovery and retention.
13. Test Agent spool behavior, Central retention, Prometheus TSDB retention, Loki retention and audit-history preservation.
14. Verify dashboard freshness, alerts and operator runbooks.

Save timestamps, release SHAs, non-secret configuration hashes, test inputs and results. CI tests must not be represented as a substitute for this actual end-to-end acceptance.

## 5. Production deployment gates

- [ ] Agent-side command receipt/acknowledgement, retry, timeout and expiry contract is approved before operational command use.
- [ ] Prometheus Remote Write non-production Agent-to-Central readback and outage/recovery acceptance passed.
- [ ] Loki real non-production readback, redaction, outage/recovery and retention acceptance passed before enabling logs.
- [ ] Agent and Laravel Bridge release versions are explicitly pinned and their actual artifacts/installers are verified.
- [ ] Ed25519 key distribution, pinned trust anchor and grant re-issuance plan approved.
- [ ] Actual Agent-to-Central activation E2E passed.
- [ ] Command receipt/acknowledgement/retry/expiry E2E passed before enabling operational commands.
- [ ] Database schema drift audit and verified backup completed.
- [ ] PHP runtime and Composer platform requirements verified.
- [ ] TLS, firewall, reverse proxy, request-size limits and rate limits reviewed.
- [ ] Secrets stored outside source control with least privilege.
- [ ] Scheduler, queue worker, process supervision and log rotation verified.
- [ ] Agent replay horizon and per-data-type MySQL/backend retention values are explicitly approved and verified; cleanup safety gates remain fail-closed until then.
- [ ] Alert delivery and incident runbooks tested.
- [ ] Retention and backup/restore tests passed.
- [ ] Rollout, rollback and forward-fix plan approved.

## 6. Explicit non-actions

- No production server, database, configuration, key or grant was accessed or changed.
- No production Prometheus or Loki endpoint was contacted.
- No production migration or key generation was executed.
- No Agent or Bridge repository was modified as part of this Central work.
- No log ingestion flag was enabled.
- No production readiness claim is made by this checklist.
