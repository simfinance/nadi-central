# NADI Agent Trial Readiness v1.0

**Status:** Draft — NOT READY for an actual Agent trial  
**Purpose:** Define the evidence and gates required for a controlled, non-production Agent trial.  
**Authority:** NADI Master Architecture Technical Specification v1.0 and NADI Agent Side Monitoring Specification v1.0.  
**Scope:** Central, Agent, Laravel Bridge, and the non-production trial environment.  
**Safety:** This document does not authorize production deployment, production telemetry, installation on a customer host, or activation of monitoring.

## 1. Trial objective and boundary

The first trial target recorded in the Master Architecture is BMI; BCA is the next pilot. The trial must use an explicitly designated non-production environment and a non-production Central endpoint. Do not point a trial Agent at the production Central URL.

The first trial must prove the complete approved lifecycle:

1. Install the signed Agent/Bridge artifacts through the approved installation path.
2. Enroll the Agent and the intended application using a one-use token.
3. Keep the application dormant until an administrator manually approves it and Central issues a valid signed Activation Grant.
4. Verify the grant on the Agent, acknowledge it, and prove the runtime activation gate opens only for the approved scope.
5. Collect only supported, explicitly granted, read-only telemetry.
6. Push a bounded JSON batch to Central and verify durable acceptance, idempotency, and outbox creation.
7. Verify asynchronous delivery to the approved non-production metrics backend.
8. Suspend/revoke the application and prove its collectors stop while control polling remains available.
9. Record all evidence, failures, and rollback results.

The trial is observability-only. It must not execute operational commands, change application/business configuration, change Nginx/firewall/network configuration, restart business services, or perform auto-remediation. Keep all log collection and Loki delivery disabled during the initial metrics-only trial.

## 2. Cross-repository implementation status

The status below is based on repository/PR records inspected on 30 November 2026. CI success is source validation, not an end-to-end Agent trial.

### 2.1 NADI Central — simfinance/nadi-central

| Item | Evidence observed | Trial implication |
|---|---|---|
| PR #1 — telemetry capability enforcement and acknowledged grants | Open Draft; CI run #46329229294 completed successfully, including PHP tests, baseline schema import, all migrations, Agent Ed25519 compatibility, Prometheus alert validation, and real Prometheus scrape. No PR review recorded. | Code validation exists; approval and integration evidence remain outstanding. |
| PR #16 — transactional telemetry outbox | Open; CI run #46338365879 completed successfully, including PHP tests, baseline schema import, all migrations, Ed25519 compatibility, alert validation, and real Prometheus scrape. No PR review recorded. | Outbox implementation is validated in CI; dependency must be reviewed and accepted before downstream integration. |
| PR #17 — backend delivery workers | Open Draft; head `4ac20e07c33beabcda0d9489a5ed43e044662243`; CI run #46367121352 completed successfully. Both PHP and backend integration jobs passed, including real Prometheus Remote Write and Loki Push receiver integration. No PR review recorded. | Worker code is CI-validated; failure-injection and full Agent-to-Central-to-backend acceptance remain required. PR #17 depends on PR #16. |
| Agent batch acceptance | Current implementation contract uses the Agent v1 JSON batch envelope, batch/idempotency identity, and sequence handling. Central returns acceptance only after its durable transaction. | Verify this exact contract against the pinned Agent build; do not substitute JSONL+gzip or alter the envelope during trial without an approved contract change. |
| Logging | Central log ingestion is disabled by default. | Keep disabled for initial trial. |

PR dependency order remains PR #1 → PR #16 → PR #17. Do not merge dependent PRs out of order or without required review/approval.

### 2.2 NADI Agent — simfinance/nadi-agent

| Item | Evidence observed | Trial implication |
|---|---|---|
| PR #1 — Central telemetry v1.1 alignment | Open; CI run #45113158192 passed on commit `370bc3f1522cee4790e5062ea1536c7045030a8c`, including gofmt, unit tests, race tests, vet, Linux AMD64/ARM64 builds. | Stream/scope and HTTP error handling changes are validated by CI; cross-repository E2E remains outstanding. |
| PR #2 — root-owned provisioning broker | Open Draft; latest described head `bff4922676d2ba3761787ab3b8e48b4b6360c6c2`; workflow #510 was observed completed successfully. | CI does not replace signed helper distribution, supported Ubuntu host validation, systemd lifecycle, sudoers review, or full rollback testing. |
| PR #3 — durable command receipt acknowledgement | Open Draft; PR description says unit tests have not yet been run. | Exclude command execution from this telemetry trial. Do not use operational commands. |
| PR #4 — Agent v0.7.6-rc.1 | Open Draft. CI artifacts are explicitly unsigned CI builds and are not authorized for installation or distribution. | Hard blocker: use no unsigned artifact. A release-signed binary/package and independently verified trust chain are required before host installation. |
| PR #5 — release verifier hardening | Open Draft; PR description says CI validation is required. | Must be validated before relying on this release-verification path. |
| PR #6 — Laravel application, queue, scheduler metrics | Open; PR description reports CI passed on its feature branch. Queue worker OS process attribution remains open because the Agent registry lacks a verified application filesystem path. | Pin exact reviewed commit and verify the current CI run before inclusion. Do not claim process-level queue-worker monitoring. |

The Agent README identifies v0.7.5-dev as a development/pilot candidate, not a production release. Its release notes state that full HTTP status/quarantine handling and live Agent-to-Central/Central-storage E2E are incomplete. The v0.7.5-dev simpiav2 installer guide is host-specific and assumes an already-enrolled Agent state; it is not proof of a generally approved plug-and-play release.

### 2.3 NADI Laravel Bridge — simfinance/nadi-laravel-agent

| Item | Evidence observed | Trial implication |
|---|---|---|
| PR #2 — Activation Grant capability mapping and installer handoff | Open Draft; workflow #95 passed on head `dcd91ae7ca4f8691d1bdfb9623c2ef8edbca69dc`. | CI validates PHP/package paths; trusted helper bootstrap, per-application identity provisioning, source-IP allowlist, and host-level tests remain blockers. |
| PR #4 — credential-file read hardening | Open Draft; workflow #98 passed on head `fa845796ee4ca8bbb0a33e49e4b291acfa25cf56`. | Security tests are validated in CI; actual runtime UID/path provisioning must be verified on the trial host. |
| PR #5 — application, queue, scheduler metrics | Open; PR description reports PHP 8.2/8.3 lint and PHPUnit checks. | Pin the exact reviewed commit and verify compatibility with the Agent branch. Queue/scheduler data must not be represented as healthy when unavailable or unsupported. |
| Package distribution | README requires a private Composer repository and authentication. The privileged helper is delivered separately through a trusted OS provisioning channel. | Trial environment must have an approved Composer distribution path and signed helper bootstrap. Do not distribute repository ZIPs or bypass signature checks. |

No PR reviews were recorded for the listed Agent and Bridge PRs at the time of this readiness inspection.

## 3. Mandatory go/no-go gates

A trial may begin only when every applicable gate below has evidence attached to the trial record.

### Gate A — version and contract freeze

- Record exact reviewed commit SHAs for Central, Agent, Bridge, and the privileged helper.
- Confirm the Agent batch envelope, scope rules, sequence/idempotency behavior, grant capability names, and endpoint response schemas are compatible across those exact commits.
- Confirm the selected Bridge endpoint set is implemented and does not return HTTP 501 for any capability to be enabled.
- Confirm the Central stream-to-capability matrix and Agent stream allowlist match exactly.
- Resolve any mismatch through an approved ADR/change request; do not improvise a wire-format or capability change during installation.

### Gate B — signed artifact and distribution trust

- Produce the Agent binary and privileged helper package from the reviewed source commits.
- Sign release artifacts with the approved protected release key.
- Publish the signed manifest, checksum, signature, and trust anchor through the approved distribution channel.
- Verify the signature and checksum independently on the disposable trial host before installation.
- Confirm the Bridge package is distributed through the approved private Composer repository.
- Reject unsigned CI artifacts and manually copied binaries.

### Gate C — isolated host and installer

- Use a disposable, explicitly designated non-production Ubuntu host with a supported architecture.
- Verify CPU, RAM, disk, OS, systemd, PHP/Laravel compatibility, and available storage before installation.
- Verify the trusted helper package, exact sudoers command, root-owned helper path, and non-root deployment-user invocation.
- Verify the Agent runtime runs as `nadi-agent`, managed by systemd, and never as root.
- Verify installer idempotency, preflight failure behavior, rollback, and recovery without overwriting existing state or credentials.
- Confirm there is no unresolved legacy Agent state requiring an unapproved migration.
- Capture pre-install state and rollback evidence without copying or exposing credentials.

### Gate D — Central and network prerequisites

- Use a separate non-production Central base URL and isolated database/schema.
- Verify DNS, TLS certificate chain, TLS 1.2 minimum, TLS 1.3 preference, and certificate validation from the trial host.
- Verify the actual source/NAT IP from the trial Central environment before any allowlist is applied.
- Verify the Bridge endpoint can be reached over HTTPS from the Central source path without silently changing Nginx, firewall, or network configuration.
- Verify the non-production MySQL account has only the required least-privilege grants.
- Verify backup/restore and storage capacity for the non-production trial environment.
- Keep signing private keys and credentials in the approved secret store; never place them in Git, shell history, logs, or trial evidence.

### Gate E — enrollment, approval, and Activation Grant

- Issue a one-use enrollment token with the approved expiry and scope.
- Enroll only the intended first-trial application. The Master Architecture identifies BMI as the first pilot target; BCA follows later.
- Verify server, Agent, application, registration, and endpoint identities are consistent.
- Verify Agent credential and application credential are separate and bound to the correct identities.
- Confirm no metrics, logs, database probes, health probes, queue/scheduler collection, or operational heartbeat occur before manual approval and a valid Activation Grant.
- Manually approve only the intended application.
- Verify the Agent validates Ed25519 signature, key ID, identity binding, grant version, expiry, monitoring-enabled flag, and capabilities.
- Verify Activation ACK is accepted by Central before telemetry ingestion is authorized.
- Test invalid signature, wrong identity, expired grant, missing capability, suspend, and revoke; each must fail closed for the affected application.
- Verify another application on the same Agent remains isolated and unaffected.

### Gate F — telemetry acceptance and backend delivery

- Begin with metrics-only streams that are implemented and explicitly granted. Do not enable logs or Loki in the first trial.
- Verify server metrics are emitted once per server and have no application ID.
- Verify application metrics and Laravel probes carry the correct application ID and use that application's credential.
- Verify the database probe is `SELECT 1`, uses the application's real Laravel database connection, has a maximum timeout of five seconds, and is cached as specified.
- Verify redaction, bounded labels/cardinality, batch limits, record limits, sequence behavior, and idempotency conflict behavior.
- Verify Central commits the accepted batch, idempotency record, and every required outbox delivery atomically before returning HTTP 200.
- Verify the outbox row remains pending/retryable during a backend outage and becomes delivered only after backend success and lease acknowledgement.
- Verify a real non-production Prometheus Remote Write receiver can query the delivered samples and preserves source observation timestamps.
- Do not claim exactly-once delivery; the delivery model is at-least-once with idempotency and recovery safeguards.

### Gate G — failure, suspend, revoke, and rollback

- Inject Agent process interruption while a batch is pending and verify restart recovery.
- Inject Central unavailability and verify bounded retry/backoff without opening the activation gate or losing durable pending data.
- Inject backend unavailability and verify outbox retry, lease recovery, and quarantine behavior.
- Verify HTTP 401, 403, 409, 410, 413, 422, 429, and 503 handling against the pinned Agent/Central contract.
- Verify expired lease owners cannot acknowledge or mutate a delivery.
- Verify spool capacity behavior is bounded and does not silently delete unacknowledged records.
- Suspend and revoke the trial application; prove collectors stop while control polling remains available.
- Verify uninstall/rollback does not delete business data, another application's state, registry history, or audit history.

### Gate H — retention and evidence

- Obtain an explicit trial retention value/policy from the project owner. Production numeric retention values are not finalized in the Master Architecture.
- Do not invent a retention period or enable destructive cleanup until the trial policy is approved.
- Attach test logs with secrets and personal/business data removed, CI links, commit SHAs, signature verification results, host inventory, activation timeline, Central batch/outbox IDs, Prometheus query results, failure-injection results, and rollback results.
- Record each acceptance criterion as PASS, FAIL, or NOT TESTED. No implied pass.

## 4. Current blockers before an actual Agent trial

| Blocker | Evidence missing / condition | Required closure |
|---|---|---|
| Release trust | Agent RC artifacts are unsigned CI builds; no approved signed Agent/helper release artifact was evidenced. | Produce and verify signed artifacts and trust chain. |
| PR governance | Relevant Central, Agent, and Bridge PRs remain open; no PR reviews were recorded in this inspection. | Complete technical review and required owner approval; preserve dependency order. |
| Full installer host proof | CI covers source/package checks, but privileged Ubuntu/systemd, trusted helper bootstrap, and end-to-end rollback are not proven on a disposable supported host. | Run controlled non-production host acceptance. |
| Bridge provisioning | Installer-managed per-application identity, credential path, activation-state path, and runtime UID boundary need host-level proof. | Complete and verify provisioning without silently editing application configuration. |
| Network allowlist | Actual Central source/NAT IP and trial host reachability are not evidenced. | Infrastructure verifies the exact source IP and HTTPS route. |
| End-to-end telemetry | CI has backend receiver integration, but no live Agent → Central → MySQL/outbox → Prometheus readback record was evidenced. | Execute the full non-production acceptance path. |
| Agent/Bridge stream compatibility | Queue/scheduler PRs are open and queue process attribution remains limited; exact commit compatibility is not frozen. | Freeze compatible commits and restrict trial to verified supported streams. |
| Failure acceptance | Automated regression coverage exists, but the full cross-component outage/restart/suspend/revoke/rollback record is missing. | Execute the defined failure-injection matrix. |
| Retention | Numeric per-type values remain open. | Approve a trial-specific policy before cleanup is enabled. |

## 5. Trial execution sequence after all gates pass

1. Approve the trial plan, host, application owner, non-production Central endpoint, retention policy, and change window.
2. Freeze and review the three repository commits and release artifacts.
3. Provision the disposable Ubuntu host and non-production Central environment.
4. Verify signatures, helper authorization, systemd identity, TLS, database least privilege, and rollback prerequisites.
5. Install the Bridge package as the non-root deployment user and install the signed Agent/helper through the approved provisioning path.
6. Enroll the Agent and first-trial application; confirm dormant state.
7. Manually approve the application and issue the scoped Activation Grant.
8. Verify grant validation and Activation ACK; only then allow the granted read-only collectors.
9. Send metrics batches; verify Central durable acceptance and outbox creation.
10. Verify Prometheus Remote Write readback and source timestamp fidelity.
11. Run outage, restart, lease, suspend, revoke, and rollback tests.
12. Review the evidence with the project owner and record the decision to proceed, remediate, or stop.

## 6. Explicitly prohibited during this trial

- No production Central endpoint, production database, or production telemetry.
- No unsigned Agent binary, helper package, or bypass of signature verification.
- No logs/Loki enablement in the initial metrics-only trial.
- No operational command execution.
- No auto-remediation, service restart, failover, process termination, or business configuration changes.
- No automatic Nginx, firewall, DNS, routing, or allowlist changes.
- No copying, printing, or uploading `state.json`, `.env`, private keys, tokens, passwords, or credentials.
- No synthetic telemetry to make dashboards appear healthy.
- No manual outbox state edits or deletion of pending delivery evidence.
- No production deployment or activation without separate explicit approval.

## 7. Decision record

**Current decision:** NO-GO for actual Agent trial. Preparation and non-production test design may continue.

**Reason:** Signed release artifacts, reviewed/pinned cross-repository commits, privileged installer/host proof, Bridge provisioning proof, network prerequisites, and live Agent-to-Central-to-backend acceptance evidence are not yet complete.

**Next decision point:** Reassess only after Gates A–H have evidence. A successful CI run alone does not change this decision.
