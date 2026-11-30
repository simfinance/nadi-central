<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nadi_telemetry_outbox', function (Blueprint $table)
        {
            $table->unsignedInteger('max_attempts')
                ->default(12)
                ->after('attempts');

            $table->dateTime('first_attempted_at', 6)
                ->nullable()
                ->after('available_at');

            $table->dateTime('last_attempted_at', 6)
                ->nullable()
                ->after('first_attempted_at');

            $table->unsignedSmallInteger('last_http_status')
                ->nullable()
                ->after('last_error_code');

            $table->unsignedInteger('delivery_duration_ms')
                ->nullable()
                ->after('last_http_status');
        });
    }

    public function down(): void
    {
        /*
         * Forward-only: delivery state is operational evidence.
         */
    }
};
