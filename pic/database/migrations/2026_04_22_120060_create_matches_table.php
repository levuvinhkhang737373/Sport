<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('matches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->foreignId('team_a_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->foreignId('team_b_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('phase', 32)->default('group');
            $table->string('group_name', 1)->nullable();
            $table->unsignedTinyInteger('match_no')->nullable();
            $table->string('stage', 10)->nullable();
            $table->string('match_key', 32)->nullable();
            $table->unsignedTinyInteger('slot_no')->nullable();
            $table->string('status', 32)->default('pending');
            $table->unsignedTinyInteger('score_a')->default(0);
            $table->unsignedTinyInteger('score_b')->default(0);
            $table->json('score_details')->nullable();
            $table->foreignId('winner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->unsignedInteger('lock_version')->default(0);
            $table->timestamps();

            $table->index(['tournament_id', 'phase']);
            $table->index(['tournament_id', 'group_name', 'match_no']);
            $table->index(['tournament_id', 'stage', 'slot_no']);
            $table->unique(['tournament_id', 'match_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matches');
    }
};
