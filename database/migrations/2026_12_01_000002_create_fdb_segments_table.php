<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Timeline (left to right): each row is one continuous ONLINE (green)
 * or OFFLINE (red) period of an fdb_entry. ended_at NULL = still lasting.
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('fdb_segments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('fdb_entry_id')->constrained('fdb_entries')->cascadeOnDelete();
            $table->enum('state', ['online', 'offline']);
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();

            $table->index(['fdb_entry_id', 'started_at']);
            $table->index(['started_at', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('fdb_segments');
    }
};
