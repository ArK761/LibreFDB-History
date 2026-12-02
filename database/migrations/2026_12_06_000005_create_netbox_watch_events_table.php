<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Log of the NetBox quick check: one row per checked MAC and check (tab "NetBox watch", by day; kept 30 days). */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('netbox_watch_events', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('at')->index();
            $table->char('mac_address', 12);
            $table->string('kind', 8);                 // id / mac
            $table->string('object', 255)->nullable();
            $table->unsignedBigInteger('object_id')->nullable();
            $table->string('name', 255)->nullable();
            $table->string('result', 16);              // same / changed / gone / found / not_found
            $table->string('detail', 500)->nullable(); // e.g. old name -> new name
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('netbox_watch_events');
    }
};
