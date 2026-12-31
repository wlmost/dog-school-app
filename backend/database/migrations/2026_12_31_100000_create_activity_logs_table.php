<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Generic activity-log table (see
     * `openspec/changes/add-activity-log-infrastructure/design.md`
     * Decision D5). Records both successful write operations and
     * security-relevant failures (login attempts, authorization
     * denials). Exclusively Laravel schema-builder methods — no
     * `DB::raw()`, no platform-specific column types, so this migration
     * runs unmodified against MySQL and PostgreSQL (CLAUDE.md
     * Abschnitt 4.2).
     */
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('actor_label')->nullable();
            $table->string('action');
            $table->string('outcome');
            $table->nullableMorphs('subject');
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->string('route')->nullable();
            $table->timestamps();

            $table->index('action');
            $table->index('outcome');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
