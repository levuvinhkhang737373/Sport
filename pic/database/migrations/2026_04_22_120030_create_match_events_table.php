<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->morphs('matchable');
            $table->unsignedInteger('sequence_no');
            $table->string('event_type', 64);
            $table->foreignId('team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('player_id')->nullable()->constrained('players')->nullOnDelete();
            $table->foreignId('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('match_period', 32)->nullable();
            $table->unsignedTinyInteger('base_minute')->nullable();
            $table->unsignedTinyInteger('stoppage_minute')->nullable();
            $table->string('decision_status', 32)->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('voided_by_event_id')->nullable()->constrained('match_events')->nullOnDelete();
            $table->timestamps();

            $table->unique(['matchable_type', 'matchable_id', 'sequence_no']);
            $table->index(['matchable_type', 'matchable_id', 'created_at'], 'match_events_match_time_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_events');
    }
};
