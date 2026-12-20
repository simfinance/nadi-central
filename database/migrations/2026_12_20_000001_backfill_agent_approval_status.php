<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $approvedAgentIds = DB::table('nadi_applications')
            ->select('agent_id')
            ->where('registration_status', 'approved')
            ->where('activation_status', 'active')
            ->where('monitoring_status', 'active')
            ->distinct();

        DB::table('nadi_agents')
            ->where('status', 'registered')
            ->whereIn('id', $approvedAgentIds)
            ->update([
                'status' => 'approved',
            ]);
    }

    public function down(): void
    {
        // Approval state is operational data and must not be downgraded.
    }
};
