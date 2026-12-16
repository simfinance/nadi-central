<?php

namespace App\Http\Controllers\Api\V1\Nadi;

use App\Http\Controllers\Controller;
use App\Models\NadiAgent;
use App\Services\Telemetry\TelemetryAuthorizationService;
use App\Services\Telemetry\TelemetryIngestionService;
use App\Services\Telemetry\TelemetryStreamRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class AgentTelemetryController extends Controller
{
    public function __construct(
        protected TelemetryIngestionService $ingestion,
        protected TelemetryAuthorizationService $authorization
    )
    {
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'protocol_version' => ['required', 'string', 'max:30'],
            'batch_id' => ['required', 'uuid'],
            'agent_instance_id' => ['required', 'uuid'],
            'sent_at' => ['required', 'date'],
            'records' => ['required', 'array', 'min:1', 'max:500'],
            'records.*.record_id' => ['required', 'uuid'],
            'records.*.stream' => ['required', 'string', Rule::in(TelemetryStreamRegistry::recognizedNames())],
            'records.*.sequence' => ['required', 'integer', 'min:1'],
            'records.*.observed_at' => ['required', 'date'],
            'records.*.collected_at' => ['required', 'date'],
            'records.*.application_id' => ['nullable', 'uuid'],
            'records.*.metric_set' => ['nullable', 'string', 'max:100'],
            'records.*.data' => ['required', 'array'],
        ]);

        if ($validator->fails())
        {
            return response()->json([
                'success' => false,
                'message' => 'Telemetry payload validation failed.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $payload = $validator->validated();
        $agent = NadiAgent::query()
            ->where('agent_instance_id', $payload['agent_instance_id'])
            ->where('installation_state', 'installed')
            ->first();

        if (!$agent)
        {
            return response()->json([
                'success' => false,
                'message' => 'Agent is not registered or is not installed.',
            ], 404);
        }

        try
        {
            $payload = $this->authorization->authorizeAndSanitize($payload, $agent);
            $ack = $this->ingestion->ingest($payload, $agent);

            return response()->json([
                'success' => true,
                'data' => $ack,
            ]);
        }
        catch (HttpException $exception)
        {
            return response()->json([
                'success' => false,
                'message' => $exception->getMessage(),
            ], $exception->getStatusCode());
        }
        catch (Throwable $exception)
        {
            report($exception);

            return response()->json([
                'success' => false,
                'message' => 'Telemetry ingestion failed.',
            ], 500);
        }
    }
}
