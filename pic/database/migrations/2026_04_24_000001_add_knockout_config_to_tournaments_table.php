<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            // Number of teams advancing from each group to the knockout stage
            $table->unsignedTinyInteger('knockout_teams_per_group')->default(2)->after('knockout_locked_at');
        });
    }

    public function down(): void
    {
        Schema::table('tournaments', function (Blueprint $table) {
            $table->dropColumn('knockout_teams_per_group');
        });
    }
};
