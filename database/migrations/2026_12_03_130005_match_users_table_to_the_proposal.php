<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Brings the users table in line with the proposal's User table: the email is what a person
     * signs in with, there is no username, and the account records its status and whether the
     * student has allowed automatic interest profiling (off unless they turn it on).
     */
    public function up(): void
    {
        // Accounts made while sign-up asked for a username only get a local address so they stay reachable.
        DB::table('users')->whereNull('email')->orderBy('id')->get(['id', 'username'])->each(
            fn ($user) => DB::table('users')->where('id', $user->id)->update(['email' => ($user->username ?: 'user'.$user->id).'@masari.test'])
        );

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
            $table->string('account_status', 30)->default('active');
            $table->boolean('profiling_enabled')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['account_status', 'profiling_enabled']);
            $table->string('username', 30)->nullable()->unique();
        });
    }
};
