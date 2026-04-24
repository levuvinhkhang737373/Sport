<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tournament_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tournament_id')->constrained()->cascadeOnDelete();
            $table->string('code', 1);
            $table->string('name', 255);
            $table->timestamps();

            $table->unique(['tournament_id', 'code']);
        });

        $now = now();

        $rows = DB::table('teams')
            ->select('tournament_id', 'group_name')
            ->whereNotNull('group_name')
            ->distinct()
            ->get();

        foreach ($rows as $row) {
            $code = strtoupper(trim((string) $row->group_name));
            if ($code === '') {
                continue;
            }

            DB::table('tournament_groups')->updateOrInsert(
                [
                    'tournament_id' => $row->tournament_id,
                    'code' => $code,
                ],
                [
                    'name' => 'Bảng '.$code,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tournament_groups');
    }
};
