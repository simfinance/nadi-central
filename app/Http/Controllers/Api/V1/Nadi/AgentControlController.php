<?php

namespace App\Http\Controllers\Api\V1\Nadi;

use App\Http\Controllers\Controller;
use App\Models\NadiAgent;
use App\Models\NadiAgentCommand;
use Illuminate\Http\Request;

class AgentControlController extends Controller
{
    public function poll(Request $request)
    {
        $validated = $request->validate([
            'agent_instance_id' => ['required', 'uuid'],
        ]);

        $agent = NadiAgent::query()
            ->where('agent_instance_id', $validated['agent_instance_id'])
            ->where('installation_state', 'installed')
            ->with('applications.endpoint')
            ->first();

        if (!$agent)
        {
            return response()->json([
                'success' => false,
                'message' => 'Agent is not registered or is not installed.',
            ], 404);
        }

        $agent->update([
            'last_control_at' => now(),
        ]);

        $applications = $agent->applications->map(function ($application) use ($agent)
        {
            $enabled = (
                $agent->status === 'approved'
                && $application->registration_status === 'approved'
                && $application->activation_status === 'active'
                && $application->monitoring_status === 'active'
                && $application->monitoring_suspended_at === null
            );

            return [
                'application_id' => $application->id,
                'name' => $application->application_name,
                'registration_status' => $application->registration_status,
                'activation_status' => $application->activation_status,
                'monitoring_status' => $application->monitoring_status,
                'endpoint' => $application->endpoint?->base_url,
                'monitoring_enabled' => $enabled,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'agent' => [
                    'id' => $agent->id,
                    'agent_instance_id' => $agent->agent_instance_id,
                    'status' => $agent->status,
                    'installation_state' => $agent->installation_state,
                    'agent_version' => $agent->agent_version,
                    'protocol_version' => $agent->protocol_version,
                ],
                'control' => [
                    'poll_interval_seconds' => 30,
                ],
                'applications' => $applications,
                'commands' => [],
                'telemetry' => [
                    'logs_enabled' => (bool) config('nadi.telemetry.logs_enabled', false),
                ],
                'server_time' => now()->toIso8601String(),
            ],
        ]);
    }

    public function acknowledge(Request $request, string $commandId)
    {
        $agent = $request->attributes->get('nadi_agent');

        if (!$agent)
        {
            return response()->json([
                'success' => false,
                'message' => 'Agent authentication required.',
            ], 401);
        }

        $command = NadiAgentCommand::query()
            ->where('agent_id', $agent->id)
            ->whereKey($commandId)
            ->first();

        if (!$command)
        {
            return response()->json([
                'success' => false,
                'message' => 'Command not found.',
            ], 404);
        }

        $command->update([
            'acknowledged_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'acknowledged' => true,
            'command_id' => $command->id,
        ]);
    }
}
