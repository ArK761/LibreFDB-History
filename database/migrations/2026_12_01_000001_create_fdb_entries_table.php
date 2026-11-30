<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * One row = one MAC seen on one switch port in one VLAN.
 * Switch and port are stored as TEXT, no foreign keys to LibreNMS,
 * so the history survives deleting a device in LibreNMS.
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('fdb_entries', function (Blueprint $table): void {
            $table->id();
            $table->char('mac_address', 12)->index();          // lowercase hex, no separators
            $table->string('vendor', 128)->nullable()->index(); // from OUI
            $table->string('device_hostname', 128)->index();
            $table->string('device_sysname', 128)->nullable()->index();
            $table->string('device_ip', 45)->nullable();
            $table->string('port_ifname', 255)->index();
            $table->string('port_ifdescr', 255)->nullable();
            $table->text('port_ifalias')->nullable();
            $table->unsignedInteger('vlan')->nullable()->index(); // VLAN number (not LibreNMS internal id)
            $table->string('vlan_name', 64)->nullable();
            $table->boolean('is_online')->default(true)->index();
            $table->dateTime('first_seen')->index();
            $table->dateTime('last_seen')->index();
            $table->dateTime('offline_since')->nullable()->index();
            // Informational only (link to LibreNMS while the device still exists). NOT a relation.
            $table->unsignedInteger('librenms_device_id')->nullable()->index();
            $table->unsignedInteger('librenms_port_id')->nullable();
            $table->timestamps();

            $table->unique(['mac_address', 'device_hostname', 'port_ifname', 'vlan'], 'fdb_entries_identity');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('fdb_entries');
    }
};
