<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('group_matches', function (Blueprint $table) {
            $table->unsignedInteger('lock_version')->default(0)->after('score2');
        });

        Schema::table('knockout_matches', function (Blueprint $table) {
            $table->unsignedInteger('lock_version')->default(0)->after('winner_team_id');
        });
    }

    public function down(): void
    {
        Schema::table('group_matches', function (Blueprint $table) {
            $table->dropColumn('lock_version');
        });

        Schema::table('knockout_matches', function (Blueprint $table) {
            $table->dropColumn('lock_version');
        });
    }
};
