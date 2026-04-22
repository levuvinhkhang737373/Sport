<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->unique()->after('id');
            $table->string('role')->default('member')->after('password');
            $table->string('email')->nullable()->change();
            $table->string('name')->nullable()->change();
        });

        DB::table('users')
            ->whereNull('username')
            ->orderBy('id')
            ->get()
            ->each(function (object $user): void {
                $base = $user->email ? strstr($user->email, '@', true) : 'user'.$user->id;
                $username = $base;
                $suffix = 1;

                while (DB::table('users')->where('username', $username)->where('id', '!=', $user->id)->exists()) {
                    $username = $base.$suffix;
                    $suffix++;
                }

                DB::table('users')->where('id', $user->id)->update([
                    'username' => $username,
                    'name' => $user->name ?: $username,
                ]);
            });

        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable(false)->change();
            $table->string('name')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
            $table->dropColumn('role');
            $table->string('email')->nullable(false)->change();
            $table->string('name')->nullable(false)->change();
        });
    }
};
