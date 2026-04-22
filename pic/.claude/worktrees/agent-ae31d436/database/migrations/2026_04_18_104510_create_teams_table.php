<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teams', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('group_name', 1);
            $table->string('code');
            $table->string('name');
            $table->decimal('rating', 4, 1);
            $table->timestamps();

            $table->unique(['tournament_id', 'code']);
            $table->unique(['tournament_id', 'group_name', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teams');
    }
};
