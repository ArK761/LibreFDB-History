<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * HISTORICAL index of MAC addresses found ANYWHERE in NetBox objects (any custom field, description, comments...).
 * Filled by "librefdb:netbox-sync" (NetBox is only read). Only changes are written:
 *  - a changed name/tenant/site/... closes the old row (valid_to) and adds a new one -> history,
 *  - an object deleted in NetBox keeps its row with deleted_at -> the MAC still shows what it was.
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('netbox_macs', function (Blueprint $table): void {
            $table->id();
            $table->char('mac_address', 12)->index();
            $table->string('object', 100);              // endpoint, e.g. dcim/devices
            $table->unsignedBigInteger('object_id');
            $table->string('name', 255)->index();
            $table->string('tenant', 255)->nullable()->index();
            $table->string('site', 255)->nullable();
            $table->string('role', 255)->nullable();
            $table->string('type', 255)->nullable();
            $table->string('status', 100)->nullable();
            $table->string('field', 255);               // where the MAC was found
            $table->string('url', 500)->nullable();
            $table->json('details')->nullable();        // everything else about the object (serial, IP, rack, tags...)
            $table->dateTime('first_seen');             // this state first seen in NetBox
            $table->dateTime('last_seen');              // this state last seen in NetBox
            $table->dateTime('valid_to')->nullable()->index(); // NULL = current state, otherwise replaced by a newer one
            $table->dateTime('deleted_at')->nullable(); // object/MAC no longer in NetBox

            $table->index(['mac_address', 'object', 'object_id']);
        });

        Schema::connection($this->connection)->create('netbox_syncs', function (Blueprint $table): void {
            $table->id();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->enum('status', ['running', 'ok', 'error'])->default('running');
            $table->unsignedInteger('objects')->default(0);
            $table->unsignedInteger('macs')->default(0);
            $table->unsignedInteger('added')->default(0);
            $table->unsignedInteger('changed')->default(0);
            $table->unsignedInteger('deleted')->default(0);
            $table->text('message')->nullable();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('netbox_syncs');
        Schema::connection($this->connection)->dropIfExists('netbox_macs');
    }
};
