<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Why an installation case exists (new MAC / known MAC not in NetBox) and what NetBox knew about the MAC before. */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->table('install_cases', function (Blueprint $table): void {
            $table->string('reason', 16)->default('new');       // new / no_netbox
            $table->string('nb_before', 500)->nullable();       // e.g. "PC10660 (deleted 12.11.2026)"
            $table->dateTime('nb_checked_at')->nullable();      // last NetBox check of this case
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->table('install_cases', function (Blueprint $table): void {
            $table->dropColumn(['reason', 'nb_before', 'nb_checked_at']);
        });
    }
};
