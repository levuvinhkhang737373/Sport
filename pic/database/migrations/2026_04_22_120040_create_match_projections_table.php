<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_projections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->morphs('matchable');
            $table->string('status', 32)->default('scheduled');
            $table->unsignedTinyInteger('score1')->nullable();
            $table->unsignedTinyInteger('score2')->nullable();
            $table->unsignedTinyInteger('et_score1')->nullable();
            $table->unsignedTinyInteger('et_score2')->nullable();
            $table->unsignedTinyInteger('pen_score1')->nullable();
            $table->unsignedTinyInteger('pen_score2')->nullable();
            $table->foreignId('winner_team_id')->nullable()->constrained('teams')->nullOnDelete();
            $table->string('result_type', 32)->nullable();
            $table->unsignedInteger('version')->default(0);
            $table->json('cards_summary')->nullable();
            $table->json('state_snapshot')->nullable();
            $table->timestamps();

            $table->unique(['matchable_type', 'matchable_id']);
            $table->index(['tournament_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_projections');
    }
};
