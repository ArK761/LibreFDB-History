<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Device display name as shown in LibreNMS (devices.display). */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->table('fdb_entries', function (Blueprint $table): void {
            $table->string('device_display', 128)->nullable()->after('device_sysname')->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('fdb_entries', function (Blueprint $table): void {
            $table->dropColumn('device_display');
        });
    }
};
