<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * VLANs from NetBox (read only), HISTORICAL: a renamed VLAN keeps its old name (valid_to), a deleted one deleted_at.
 * vlan_names = which NetBox VLAN belongs to a VLAN ID on a given LibreNMS switch (site / group scope), rebuilt
 * on every NetBox refresh.
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('netbox_vlans', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('netbox_id')->index();
            $table->unsignedSmallInteger('vid')->index();
            $table->string('name', 255);
            $table->string('group_name', 255)->nullable();
            $table->string('scope', 64)->nullable();     // site:5, region:3, sitegroup:2, location:7, global
            $table->string('status', 64)->nullable();
            $table->string('tenant', 255)->nullable();
            $table->string('url', 500)->nullable();
            $table->dateTime('first_seen');
            $table->dateTime('last_seen');
            $table->dateTime('valid_to')->nullable()->index();
            $table->dateTime('deleted_at')->nullable();
        });

        Schema::connection($this->connection)->create('vlan_names', function (Blueprint $table): void {
            $table->unsignedInteger('librenms_device_id');
            $table->unsignedSmallInteger('vid');
            $table->unsignedBigInteger('netbox_id')->nullable();
            $table->string('name', 255)->nullable();
            $table->string('group_name', 255)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('note', 32)->nullable();      // ambiguous / not_found / no_switch
            $table->primary(['librenms_device_id', 'vid']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('vlan_names');
        Schema::connection($this->connection)->dropIfExists('netbox_vlans');
    }
};
