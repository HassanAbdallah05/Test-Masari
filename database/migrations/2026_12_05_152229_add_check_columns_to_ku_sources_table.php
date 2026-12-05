<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** What the KU Update Agent last saw at each source: when it looked, whether it got through, and a fingerprint of the content. */
    public function up(): void
    {
        Schema::table('ku_sources', function (Blueprint $table) {
            $table->timestamp('last_checked_at')->nullable();
            $table->boolean('last_check_ok')->nullable();
            $table->string('content_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ku_sources', function (Blueprint $table) {
            $table->dropColumn(['last_checked_at', 'last_check_ok', 'content_hash']);
        });
    }
};
