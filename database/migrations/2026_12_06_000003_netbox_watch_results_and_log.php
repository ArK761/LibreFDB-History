<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Result of the last quick check per watched object / MAC + a log of the quick checks (tab "NetBox watch"). */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        foreach (['netbox_watch', 'netbox_watch_mac'] as $t) {
            Schema::connection($this->connection)->table($t, function (Blueprint $table): void {
                $table->dateTime('checked_at')->nullable();
                $table->string('result', 16)->nullable();   // same / changed / gone / found / not_found
            });
        }
        Schema::connection($this->connection)->create('netbox_watch_log', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('at')->index();
            $table->unsignedInteger('by_id')->default(0);
            $table->unsignedInteger('by_mac')->default(0);
            $table->unsignedInteger('found')->default(0);
            $table->unsignedInteger('changed')->default(0);
            $table->string('error', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('netbox_watch_log');
        foreach (['netbox_watch', 'netbox_watch_mac'] as $t) {
            Schema::connection($this->connection)->table($t, function (Blueprint $table): void {
                $table->dropColumn(['checked_at', 'result']);
            });
        }
    }
};
