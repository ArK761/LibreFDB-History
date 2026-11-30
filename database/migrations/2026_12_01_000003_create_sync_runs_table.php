<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Log of every synchronization run (read from LibreNMS -> write to plugin DB). */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('started_at')->index();
            $table->dateTime('finished_at')->nullable();
            $table->enum('status', ['running', 'ok', 'error'])->default('running');
            $table->unsignedInteger('seen')->default(0);
            $table->unsignedInteger('added')->default(0);
            $table->unsignedInteger('went_offline')->default(0);
            $table->unsignedInteger('came_online')->default(0);
            $table->text('message')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('sync_runs');
    }
};
