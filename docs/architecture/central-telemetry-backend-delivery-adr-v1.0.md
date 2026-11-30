# Central Telemetry Backend Delivery — Architecture Decision Record v1.0

**Status:** Approved for implementation
**Decision date:** 30 November 2026
**Repository:** `simfinance/nadi-central`
**Implementation branch:** `feature/telemetry-backend-outbox`
**Supersedes:** `central-telemetry-backend-delivery-decision-v1.0.md` (proposal)

## 1. Decision

NADI Central will retain MySQL as the durable intake and transactional coordination store, while forwarding accepted telemetry asynchronously to the appropriate long-term backend.

- Metrics: Prometheus Remote Write for accepted metric samples, preserving the existing authenticated scrape exporter for current-state health and operator visibility.
- Logs: Loki Push API for approved log streams.
- Events and HTTP request/error events: MySQL/event store; they are not sent to Prometheus.
- Audit and approval history: MySQL and excluded from telemetry cleanup.
- Delivery coordination: durable MySQL outbox with independent backend delivery, retry, lease recovery, quarantine, and observable delivery health.

## 2. Agent acknowledgement boundary

Agent HTTP 200 with `data.status = accepted` means that Central has committed, in one MySQL transaction:

1. The batch and its idempotency state.
2. The accepted telemetry records and stream/sequence state.
3. One durable outbox delivery for each enabled destination represented by new, non-duplicate records.

It does **not** mean Prometheus or Loki has already accepted the data. Backend delivery is asynchronous. If the MySQL transaction fails, Central must not return a successful acknowledgement. Replayed batches return the stored acknowledgement and must not create duplicate outbox deliveries.

## 3. Backend protocols

### 3.1 Prometheus

- Use Prometheus Remote Write v1 protocol.
- Keep `GET /api/internal/prometheus/metrics` and its Bearer authentication as the current-state exporter.
- Remote Write must preserve each accepted metric sample's source observation timestamp.
- Only explicitly mapped numeric metric fields and bounded labels may be sent. Arbitrary payload keys, user identifiers, request IDs, raw URI paths, and other high-cardinality or sensitive values must not become labels.
- Remote Write endpoint, authentication, TLS trust, and receiver compatibility are deployment configuration, not hard-coded values.

### 3.2 Loki

- Use the Loki Push API.
- Only streams explicitly marked as log streams and authorized by the existing Activation Grant capability checks may be enqueued.
- Apply the existing sanitizer and an explicit stable-label allowlist. Candidate labels are environment, server identity, application identity, and stream. Per-request values belong in structured metadata or the log body, not labels.
- Loki endpoint, authentication, TLS trust, tenant ID (when required), and retention configuration are deployment configuration.
- Logs remain disabled until Central's Loki adapter and non-production end-to-end tests pass.

## 4. Agent wire compatibility

For protocol v1, retain the existing JSON batch envelope with `Content-Type: application/json`, because the inspected Agent sender and Central receiver currently agree on that format.

The JSONL+gzip description in the Agent Side Monitoring Specification is a documentation mismatch. Do not silently change either deployed side. A future JSONL+gzip transport requires a separately versioned protocol and compatibility rollout.

## 5. Scope and capabilities

- Preserve current capability mappings for streams already mapped in `TelemetryStreamRegistry`.
- Do not enable currently unmapped streams (`nginx_access_logs`, `application_events`, `nginx_http_requests`, `application_http_requests`, `application_http_errors`) until their capability names, scopes, producer support, sanitization, and tests are separately approved.
- Do not infer collector support from a capability name in an Activation Grant.

## 6. Delivery lifecycle

Outbox states:

- `pending`: committed and awaiting dispatch.
- `processing`: claimed under a time-limited lease.
- `retry_wait`: transient delivery failure; retry scheduled.
- `delivered`: backend accepted the request.
- `quarantined`: terminal policy threshold reached; retained for operator inspection.

Workers must claim rows atomically, recover expired leases, use bounded exponential backoff with jitter, persist sanitized failure metadata, and never silently discard failed deliveries. Each delivery is unique by batch and backend. Prometheus and Loki workers fail independently so an outage in one destination does not block the other or Agent ingestion.

The initial implementation must make retry count, retry age, lease duration, batch size, and quarantine policy configurable with conservative defaults documented in configuration. No arbitrary fixed retention period is approved by this ADR.

## 7. Retention and deletion safety

- Prometheus TSDB retention is configured and verified on the Prometheus service.
- Loki retention is configured and verified through Loki compactor policy.
- MySQL staging rows and outbox payloads are retained until all required deliveries are terminal and the approved deduplication/replay safety window has elapsed.
- Idempotency keys must outlive the maximum Agent retry/replay window.
- Unresolved telemetry gaps and audit/approval history must not be deleted by telemetry cleanup.
- The implementation must not invent a global numeric retention period. Deployment values must be reviewed against capacity, recovery, and compliance requirements before activation.

## 8. Security requirements

- Never store backend credentials in source control or outbox payloads.
- Use TLS verification by default; insecure TLS bypass is not an operational option.
- Keep Prometheus and Loki endpoints on private/internal network paths where possible.
- Use least-privilege credentials and separate secrets per backend.
- Redact secrets and sensitive fields before outbox insertion.
- Restrict Loki labels to a fixed allowlist and bound their values.
- Do not expose delivery payloads or backend credentials in application logs or operator APIs.

## 9. Verification gates

Implementation is not complete until CI covers:

1. Atomic telemetry + idempotency + outbox commit and rollback.
2. Duplicate batch replay with no duplicate outbox rows.
3. Prometheus Remote Write protocol encoding, timestamp fidelity, authentication, TLS verification, retry, and outage recovery against a real compatible test receiver.
4. Loki Push API formatting, labels, tenant/auth handling, retry, and outage recovery against a real Loki test service.
5. Lease recovery, duplicate worker claims, backoff, quarantine, and backend isolation.
6. Log sanitization and label-cardinality restrictions.
7. Retention deletion safety and audit/gap preservation.
8. Full non-production Agent → Central → MySQL → Prometheus/Loki acceptance test.

Passing CI does not prove production service health. Production rollout remains blocked until target server runtime, database compatibility/schema drift, TLS, firewall, credentials, backup/restore, service supervision, backend retention, and actual Agent release compatibility are verified.

## 10. Explicit non-actions

- No production server, database, Prometheus, Loki, key, grant, or configuration has been accessed or changed.
- No production log-ingestion flag has been enabled.
- No Agent repository or deployed Agent has been modified.
- No production migration or service installation is authorized by this ADR.
