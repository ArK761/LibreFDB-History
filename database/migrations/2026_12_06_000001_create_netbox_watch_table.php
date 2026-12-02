<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* NetBox objects checked often (by ID, GET only) after a change in the FDB, until the next full NetBox refresh. */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('netbox_watch', function (Blueprint $table): void {
            $table->string('object', 255);
            $table->unsignedBigInteger('object_id');
            $table->char('mac_address', 12);
            $table->string('reason', 32);
            $table->dateTime('since');
            $table->primary(['object', 'object_id']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('netbox_watch');
    }
};
