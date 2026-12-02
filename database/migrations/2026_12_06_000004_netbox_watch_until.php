<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* How long a watched object / MAC is checked: NULL = until the next full NetBox refresh, otherwise until this time. */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        foreach (['netbox_watch', 'netbox_watch_mac'] as $t) {
            Schema::connection($this->connection)->table($t, function (Blueprint $table): void {
                $table->dateTime('until')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['netbox_watch', 'netbox_watch_mac'] as $t) {
            Schema::connection($this->connection)->table($t, function (Blueprint $table): void {
                $table->dropColumn('until');
            });
        }
    }
};
