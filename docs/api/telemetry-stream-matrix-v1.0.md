# NADI Central Telemetry Stream Matrix v1.0

Status: Central and Go Agent capability mappings are aligned. Runtime emission is conditional on actual collector output and administrator approval.

## Central source of truth

The stream matrix is defined in:

- `app/Services/Telemetry/TelemetryStreamRegistry.php`

The registry is used for request validation, stream recognition, scope validation, capability authorization, and log classification.

A recognized stream is not necessarily authorized. Streams without a capability mapping are rejected with HTTP 422 and are not persisted.

## Mapped streams

The following 14 streams have explicit capability and scope mappings.

| Stream | Required capability | Scope | Log |
|---|---|---|---|
| `server_metrics` | `server_metrics` | Server | No |
| `nginx_metrics` | `server_metrics` | Server | No |
| `nginx_error_logs` | `system_logs` | Server | Yes |
| `application_metrics` | `application_metrics` | Application | No |
| `application_http_requests` | `application_metrics` | Application | No |
| `application_http_errors` | `application_metrics` | Application | No |
| `application_events` | `application_metrics` | Application | Yes |
| `application_logs` | `application_logs` | Application | Yes |
| `database_metrics` | `database_monitoring` | Application | No |
| `database_connections` | `database_monitoring` | Application | No |
| `queue_metrics` | `queue_monitoring` | Application | No |
| `queue_jobs` | `queue_monitoring` | Application | No |
| `scheduler_metrics` | `scheduler_monitoring` | Application | No |
| `scheduler_events` | `scheduler_monitoring` | Application | No |

Server streams omit `application_id`. Application streams carry the exact `application_id` owned by the Agent and are accepted only when the application is approved and monitoring is active.

Log telemetry remains controlled by the Agent's local configuration and Central's capability authorization. The `application_events` stream is classified as log data and requires the `application_metrics` capability. Central reports the global `telemetry.logs_enabled` setting in Control Poll. The Agent sends application events/logs only when that setting and its local `NADI_AGENT_LOG_TELEMETRY_ENABLED` option are both enabled.

## Recognized but unmapped streams

These three stream names remain recognized for explicit compatibility handling. They have no capability mapping and are rejected by authorization with HTTP 422; they are not stored.

| Stream | Scope | Current gap |
|---|---|---|
| `nginx_vhost_metrics` | Server | No per-vhost collector source is currently wired to Agent delivery |
| `nginx_access_logs` | Server | No access-log collector/payload contract is currently wired to Agent delivery |
| `nginx_http_requests` | Server | No Nginx vhost/HTTP request metrics source is currently configured |

Do not infer capability from a stream prefix. A new stream requires an explicit capability, scope, payload schema, persistence path, and coordinated Central-Agent contract update.

## Agent runtime emission

The Go Agent emits records only when the relevant source data exists:

- `server_metrics`: host CPU, memory, disk, network, load, and uptime snapshot.
- `nginx_metrics`: actual Nginx process/service collector snapshot. HTTP endpoint and Nginx metrics endpoint status are reported as unavailable when no endpoint is configured; no request counters are fabricated.
- `application_metrics`: Laravel Bridge health, information, and metrics snapshot.
- `application_http_requests` and `application_http_errors`: emitted only when the Bridge metrics payload contains the corresponding HTTP counter/timing keys.
- `application_events`: emitted from the Bridge event collector when bounded event records exist and both Central and Agent log-telemetry gates are enabled. Supported event types are HTTP 5xx responses, application exceptions, queue job failures, scheduled task failures, outbound HTTP failures, and a dropped-event summary. Each event carries timestamp, event type, and severity; exception messages and request payloads are not included. The Bridge caps the in-memory event queue at 100 entries and reports dropped events.
- `database_metrics` and `database_connections`: emitted from the actual Bridge database response when available or degraded and data is present.
- `queue_metrics` and `queue_jobs`: emitted from the actual queue response; the dedicated jobs stream requires an available `job_metrics` group.
- `scheduler_metrics` and `scheduler_events`: emitted from the actual scheduler response; the dedicated events stream requires an available `task_metrics` group.
- `application_logs`: emitted from collected application log entries when enabled.
- `nginx_error_logs`: emitted only when system-log telemetry is explicitly enabled, a log path is configured, and entries are collected.

`nginx_vhost_metrics`, `nginx_access_logs`, and `nginx_http_requests` remain recognized but unmapped until real collector sources and payload contracts are implemented. They are not represented by fabricated or placeholder records.

## Change policy

Any new stream or change to stream names, capability mappings, scope, or payload contracts must be coordinated across Central and Agent and covered by integration tests.
