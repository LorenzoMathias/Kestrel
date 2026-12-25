<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('snapshots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('monitor_id')->constrained('monitors')->cascadeOnDelete();
            $table->char('content_hash', 64);
            $table->text('extracted_text');
            $table->jsonb('diff_payload')->nullable();
            $table->smallInteger('http_status')->nullable();
            $table->integer('response_time_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        DB::statement('CREATE INDEX snapshots_monitor_id_created_at_desc_index ON snapshots (monitor_id, created_at DESC)');
    }

    public function down(): void
    {
        Schema::dropIfExists('snapshots');
    }
};
