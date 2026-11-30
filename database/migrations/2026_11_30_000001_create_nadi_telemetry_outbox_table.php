<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nadi_telemetry_outbox'))
        {
            return;
        }

        Schema::create('nadi_telemetry_outbox', function (Blueprint $table)
        {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_0900_ai_ci';

            $table->char('id', 36)
                ->charset('ascii')
                ->collation('ascii_bin')
                ->primary();

            $table->char('batch_id', 36)
                ->charset('ascii')
                ->collation('ascii_bin');

            $table->string('backend', 20);
            $table->json('payload');
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('available_at', 6);
            $table->char('lease_token', 36)
                ->charset('ascii')
                ->collation('ascii_bin')
                ->nullable();
            $table->dateTime('lease_expires_at', 6)->nullable();
            $table->dateTime('delivered_at', 6)->nullable();
            $table->dateTime('quarantined_at', 6)->nullable();
            $table->string('last_error_code', 100)->nullable();
            $table->string('last_error_message', 1000)->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);

            $table->unique(
                ['batch_id', 'backend'],
                'uq_nadi_telemetry_outbox_batch_backend'
            );

            $table->index(
                ['backend', 'status', 'available_at'],
                'idx_nadi_telemetry_outbox_due'
            );

            $table->index(
                ['status', 'lease_expires_at'],
                'idx_nadi_telemetry_outbox_lease'
            );

            $table->index(
                ['backend', 'delivered_at'],
                'idx_nadi_telemetry_outbox_delivered'
            );

            $table->foreign(
                'batch_id',
                'fk_nadi_telemetry_outbox_batch'
            )
                ->references('id')
                ->on('nadi_telemetry_batches')
                ->onDelete('restrict')
                ->onUpdate('restrict');
        });
    }

    public function down(): void
    {
        /*
         * Intentionally forward-only.
         *
         * Outbox rows are delivery evidence and may be required for replay
         * or operational investigation. Do not drop them in a routine rollback.
         */
    }
};
