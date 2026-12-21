<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('nadi_agent_credentials');
        Schema::dropIfExists('nadi_application_credentials');
        Schema::dropIfExists('nadi_activation_grants');
    }

    public function down(): void
    {
        /*
         * Forward-only migration.
         * Legacy credentials and signed activation grants are intentionally retired.
         */
    }
};
