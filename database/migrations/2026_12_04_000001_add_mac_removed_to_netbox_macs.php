<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* The NetBox object still exists, only this MAC is no longer on it (MAC changed), so it is not "deleted". */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->table('netbox_macs', function (Blueprint $table): void {
            $table->boolean('mac_removed')->default(false)->after('deleted_at');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('netbox_macs', function (Blueprint $table): void {
            $table->dropColumn('mac_removed');
        });
    }
};
