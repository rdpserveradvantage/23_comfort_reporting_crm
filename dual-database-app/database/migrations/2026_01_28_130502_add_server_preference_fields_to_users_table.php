<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('preferred_server', 10)->nullable()->after('remember_token');
            $table->string('last_server_access', 10)->nullable()->after('preferred_server');
            $table->timestamp('last_server_access_at')->nullable()->after('last_server_access');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['preferred_server', 'last_server_access', 'last_server_access_at']);
        });
    }
};
