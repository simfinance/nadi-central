<?php

namespace App\Services\Agent;

use App\Models\NadiAgent;
use App\Models\NadiApplication;
use App\Models\NadiApplicationEndpoint;
use App\Models\NadiRegistration;
use App\Models\NadiServer;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class EnrollmentService
{
    public function enroll(array $data): array
    {
        return DB::transaction(function () use ($data)
        {
            $agent = NadiAgent::query()
                ->where('agent_instance_id', $data['agent']['agent_instance_id'])
                ->lockForUpdate()
                ->first();

            $isNewAgent = !$agent;
            $coreInstalled = (bool) ($data['agent']['core_installed'] ?? true);

            if ($agent)
            {
                $server = $agent->server;

                if (!$server)
                {
                    throw new RuntimeException('Registered Agent has no server identity.');
                }

                $server->update([
                    'hostname' => $data['server']['hostname'],
                    'ip_address' => $data['server']['ip_address'] ?? null,
                    'os_name' => $data['server']['os_name'] ?? null,
                    'os_version' => $data['server']['os_version'] ?? null,
                    'architecture' => $data['server']['architecture'] ?? null,
                ]);

                $agent->update([
                    'agent_version' => $data['agent']['agent_version'],
                    'protocol_version' => $data['agent']['protocol_version'],
                    'installation_state' => $coreInstalled ? 'installed' : 'uninstalled',
                    'installed_at' => $coreInstalled
                        ? ($agent->installed_at ?? now())
                        : $agent->installed_at,
                    'uninstalled_at' => $coreInstalled
                        ? null
                        : ($agent->uninstalled_at ?? now()),
                ]);
            }
            else
            {
                $server = NadiServer::create([
                    'hostname' => $data['server']['hostname'],
                    'ip_address' => $data['server']['ip_address'] ?? null,
                    'os_name' => $data['server']['os_name'] ?? null,
                    'os_version' => $data['server']['os_version'] ?? null,
                    'architecture' => $data['server']['architecture'] ?? null,
                    'status' => 'registered',
                ]);

                $agent = NadiAgent::create([
                    'server_id' => $server->id,
                    'agent_instance_id' => $data['agent']['agent_instance_id'],
                    'agent_version' => $data['agent']['agent_version'],
                    'protocol_version' => $data['agent']['protocol_version'],
                    'installation_state' => $coreInstalled ? 'installed' : 'uninstalled',
                    'status' => 'pending',
                    'installed_at' => $coreInstalled ? now() : null,
                    'uninstalled_at' => $coreInstalled ? null : now(),
                ]);
            }

            $applicationResponses = [];

            foreach ($data['applications'] ?? [] as $applicationData)
            {
                $application = NadiApplication::query()
                    ->where('application_key', $applicationData['application_key'])
                    ->first();

                if ($application && $application->agent_id !== $agent->id)
                {
                    throw new RuntimeException(
                        'Application key is already registered to another Agent.'
                    );
                }

                if (!$application)
                {
                    $application = NadiApplication::create([
                        'agent_id' => $agent->id,
                        'application_name' => $applicationData['application_name'],
                        'application_key' => $applicationData['application_key'],
                        'environment' => $applicationData['environment'],
                        'framework' => 'laravel',
                        'framework_version' => $applicationData['framework_version'] ?? null,
                        'php_version' => $applicationData['php_version'] ?? null,
                        'registration_status' => 'pending',
                        'activation_status' => 'pending',
                        'monitoring_status' => 'dormant',
                        'registered_at' => now(),
                    ]);
                }
                else
                {
                    $application->update([
                        'application_name' => $applicationData['application_name'],
                        'environment' => $applicationData['environment'],
                        'framework_version' => $applicationData['framework_version'] ?? null,
                        'php_version' => $applicationData['php_version'] ?? null,
                    ]);
                }

                $endpoint = NadiApplicationEndpoint::updateOrCreate(
                    ['application_id' => $application->id],
                    [
                        'base_url' => rtrim($applicationData['base_url'], '/'),
                        'endpoint_prefix' => '/_nadi/v1',
                        'verification_status' => 'pending',
                    ]
                );

                $registration = NadiRegistration::firstOrCreate(
                    [
                        'application_id' => $application->id,
                        'agent_id' => $agent->id,
                    ],
                    [
                        'registration_status' => 'pending',
                        'requested_at' => now(),
                    ]
                );

                $applicationResponses[] = [
                    'application_id' => $application->id,
                    'application_key' => $application->application_key,
                    'application_name' => $application->application_name,
                    'environment' => $application->environment,
                    'registration_id' => $registration->id,
                    'registration_status' => $application->registration_status,
                    'activation_status' => $application->activation_status,
                    'monitoring_status' => $application->monitoring_status,
                    'endpoint' => $endpoint->base_url . $endpoint->endpoint_prefix,
                ];
            }

            return [
                'response' => [
                    'success' => true,
                    'message' => 'Registration received and waiting for approval of applicable producer scopes.',
                    'data' => [
                        'server_id' => $server->id,
                        'agent_id' => $agent->id,
                        'agent_instance_id' => $agent->agent_instance_id,
                        'agent_status' => $agent->status,
                        'installation_state' => $agent->installation_state,
                        'control' => [
                            'poll_url' => url('/api/v1/nadi/agent/control/poll'),
                            'poll_interval_seconds' => 30,
                        ],
                        'applications' => $applicationResponses,
                    ],
                ],
                'replayed' => !$isNewAgent,
            ];
        }, 3);
    }
}
