<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('queue-monitor.database_connection') ?: parent::getConnection();
    }

    public function up(): void
    {
        Schema::create('queue_monitor_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->nullable()->index();
            $table->string('job_id')->nullable();
            $table->string('connection');
            $table->string('queue');
            $table->string('name')->index();
            $table->string('status', 20)->index();
            $table->unsignedInteger('attempts')->default(1);
            $table->string('worker')->nullable();
            $table->unsignedBigInteger('wait_ms')->nullable();
            $table->unsignedBigInteger('runtime_ms')->nullable();
            $table->text('exception')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable()->index();
            $table->index(['connection', 'queue']);
        });

        Schema::create('queue_monitor_metrics', function (Blueprint $table) {
            $table->id();
            $table->timestamp('bucket')->useCurrent();
            $table->string('connection');
            $table->string('queue');
            $table->unsignedInteger('processed')->default(0);
            $table->unsignedInteger('failed')->default(0);
            $table->unsignedInteger('released')->default(0);
            $table->unsignedBigInteger('runtime_total_ms')->default(0);
            $table->unsignedBigInteger('runtime_max_ms')->default(0);
            $table->unsignedBigInteger('wait_total_ms')->default(0);
            $table->unique(['bucket', 'connection', 'queue']);
        });

        Schema::create('queue_monitor_workers', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('hostname');
            $table->unsignedInteger('pid');
            $table->string('connection');
            $table->string('queue');
            $table->string('status', 20);
            $table->string('current_job')->nullable();
            $table->unsignedInteger('jobs_processed')->default(0);
            $table->unsignedInteger('memory_mb')->default(0);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('job_started_at')->nullable();
            $table->timestamp('busy_until')->nullable();
            $table->timestamp('last_seen_at')->useCurrent()->index();
        });

        Schema::create('queue_monitor_audits', function (Blueprint $table) {
            $table->id();
            $table->string('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('action', 50)->index();
            $table->string('connection')->nullable();
            $table->string('queue')->nullable();
            $table->text('target')->nullable();
            $table->text('meta')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('queue_monitor_audits');
        Schema::dropIfExists('queue_monitor_workers');
        Schema::dropIfExists('queue_monitor_metrics');
        Schema::dropIfExists('queue_monitor_jobs');
    }
};
