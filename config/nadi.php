<?php

return [
    'mfa' => [
        'totp_window_steps' => (int) env(
            'NADI_MFA_TOTP_WINDOW_STEPS',
            2
        ),
        'totp_clock_offset_seconds' => (int) env(
            'NADI_MFA_TOTP_CLOCK_OFFSET_SECONDS',
            0
        ),
    ],

    'release_manifest' => [
        'enabled' => (bool) env(
            'NADI_AGENT_RELEASE_MANIFEST_ENABLED',
            false
        ),
    ],

    'activation' => [
        'key_id' => env(
            'NADI_ACTIVATION_KEY_ID',
            'nadi-central-2026-01'
        ),

        'private_key_path' => env(
            'NADI_ACTIVATION_PRIVATE_KEY',
            '/etc/nadi-central/keys/activation-ed25519-seed.key'
        ),

        'public_key_path' => env(
            'NADI_ACTIVATION_PUBLIC_KEY',
            '/etc/nadi-central/keys/activation-ed25519-public.key'
        ),

        'public_key_fingerprint' => '160a8cfa0ebe7b109230a6c15c8f3aa7fc0bfa4f8cdb1239de9bb8dee348ba25',

        'grant_lifetime_days' => (int) env(
            'NADI_ACTIVATION_GRANT_LIFETIME',
            30
        ),

        'capabilities' => [
            'server_metrics',
            'application_metrics',
            'database_monitoring',
            'queue_monitoring',
            'scheduler_monitoring',
            'system_logs',
            'application_logs',
        ],
    ],

    'agent_commands' => [
        'delivery_retry_seconds' => (int) env(
            'NADI_AGENT_COMMAND_DELIVERY_RETRY_SECONDS',
            60
        ),
    ],

    'telemetry' => [
        'logs_enabled' => (bool) env(
            'NADI_TELEMETRY_LOGS_ENABLED',
            false
        ),
    ],

    'telemetry_outbox' => [
        'max_batch_size' => (int) env(
            'NADI_TELEMETRY_OUTBOX_MAX_BATCH_SIZE',
            25
        ),
        'max_attempts' => (int) env(
            'NADI_TELEMETRY_OUTBOX_MAX_ATTEMPTS',
            12
        ),
        'max_retry_age_hours' => (int) env(
            'NADI_TELEMETRY_OUTBOX_MAX_RETRY_AGE_HOURS',
            72
        ),
        'agent_replay_horizon_hours' => env(
            'NADI_AGENT_REPLAY_HORIZON_HOURS'
        ),
        'lease_seconds' => (int) env(
            'NADI_TELEMETRY_OUTBOX_LEASE_SECONDS',
            60
        ),
        'retry_base_seconds' => (int) env(
            'NADI_TELEMETRY_OUTBOX_RETRY_BASE_SECONDS',
            5
        ),
        'retry_max_seconds' => (int) env(
            'NADI_TELEMETRY_OUTBOX_RETRY_MAX_SECONDS',
            900
        ),
        'http_timeout_seconds' => (int) env(
            'NADI_TELEMETRY_BACKEND_HTTP_TIMEOUT_SECONDS',
            10
        ),
        'connect_timeout_seconds' => (int) env(
            'NADI_TELEMETRY_BACKEND_CONNECT_TIMEOUT_SECONDS',
            3
        ),
        'prometheus' => [
            'url' => env('NADI_PROMETHEUS_REMOTE_WRITE_URL', ''),
            'token' => env('NADI_PROMETHEUS_REMOTE_WRITE_TOKEN', ''),
        ],
        'loki' => [
            'url' => env('NADI_LOKI_PUSH_URL', ''),
            'token' => env('NADI_LOKI_PUSH_TOKEN', ''),
            'tenant_id' => env('NADI_LOKI_TENANT_ID', ''),
        ],
    ],

    'alertmanager' => [
        'webhook_token' => env(
            'NADI_ALERTMANAGER_WEBHOOK_TOKEN',
            ''
        ),
    ],

    'grafana' => [
        'internal_url' => env('NADI_GRAFANA_INTERNAL_URL', 'http://127.0.0.1:3000'),
        'public_path' => env('NADI_GRAFANA_PUBLIC_PATH', '/grafana/'),
        'dashboard_uid' => env('NADI_GRAFANA_DASHBOARD_UID', ''),
        'org_id' => (int) env('NADI_GRAFANA_ORG_ID', 1),
    ],

    'prometheus' => [
        'metrics_token' => env(
            'NADI_PROMETHEUS_METRICS_TOKEN',
            ''
        ),

        'base_url' => env(
            'NADI_PROMETHEUS_URL',
            'http://127.0.0.1:9090'
        ),

        'connect_timeout_seconds' => (int) env(
            'NADI_PROMETHEUS_CONNECT_TIMEOUT_SECONDS',
            2
        ),

        'timeout_seconds' => (int) env(
            'NADI_PROMETHEUS_TIMEOUT_SECONDS',
            5
        ),

        'cache_seconds' => (int) env(
            'NADI_PROMETHEUS_QUERY_CACHE_SECONDS',
            10
        ),

        'max_range_hours' => (int) env(
            'NADI_PROMETHEUS_MAX_RANGE_HOURS',
            168
        ),

        'max_data_points' => (int) env(
            'NADI_PROMETHEUS_MAX_DATA_POINTS',
            11000
        ),
    ],
];
