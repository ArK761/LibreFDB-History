<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Switches and ports are identified by their LibreNMS ID (not by name), so a rename
 * keeps the same history. Every name a device/port ever had is kept with validity time.
 * Devices/ports deleted in LibreNMS stay here (deleted_at).
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        $schema = Schema::connection($this->connection);

        $schema->create('devices', function (Blueprint $table): void {
            $table->unsignedInteger('librenms_device_id')->primary();
            $table->string('hostname', 128)->index();
            $table->string('sysname', 128)->nullable()->index();
            $table->string('display', 128)->nullable()->index();
            $table->string('ip', 45)->nullable();
            $table->dateTime('first_seen');
            $table->dateTime('last_seen');
            $table->dateTime('deleted_at')->nullable()->index(); // gone from LibreNMS
        });

        $schema->create('device_names', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('librenms_device_id')->index();
            $table->string('hostname', 128)->index();
            $table->string('sysname', 128)->nullable()->index();
            $table->string('display', 128)->nullable()->index();
            $table->string('ip', 45)->nullable();
            $table->dateTime('valid_from');
            $table->dateTime('valid_to')->nullable(); // NULL = current name
        });

        $schema->create('ports', function (Blueprint $table): void {
            $table->unsignedInteger('librenms_port_id')->primary();
            $table->unsignedInteger('librenms_device_id')->index();
            $table->bigInteger('ifindex')->nullable();
            $table->string('ifname', 255)->nullable()->index();
            $table->string('ifdescr', 255)->nullable();
            $table->text('ifalias')->nullable();
            $table->dateTime('first_seen');
            $table->dateTime('last_seen');
            $table->dateTime('deleted_at')->nullable()->index();
        });

        $schema->create('port_names', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('librenms_port_id')->index();
            $table->string('ifname', 255)->nullable()->index();
            $table->string('ifdescr', 255)->nullable();
            $table->text('ifalias')->nullable();
            $table->dateTime('valid_from');
            $table->dateTime('valid_to')->nullable();
        });

        // FDB entry identity: MAC + LibreNMS device ID + port + VLAN (instead of names).
        $schema->table('fdb_entries', function (Blueprint $table): void {
            $table->string('port_key', 300)->nullable()->after('librenms_port_id');
        });
        DB::connection($this->connection)->update(
            "UPDATE fdb_entries SET port_key = IF(librenms_port_id > 0, CONCAT('p', librenms_port_id), CONCAT('n:', port_ifname))"
        );
        $schema->table('fdb_entries', function (Blueprint $table): void {
            $table->dropUnique('fdb_entries_identity');
            $table->unique(['mac_address', 'librenms_device_id', 'port_key', 'vlan'], 'fdb_entries_identity_id');
        });
    }

    public function down(): void
    {
        $schema = Schema::connection($this->connection);
        $schema->table('fdb_entries', function (Blueprint $table): void {
            $table->dropUnique('fdb_entries_identity_id');
            $table->unique(['mac_address', 'device_hostname', 'port_ifname', 'vlan'], 'fdb_entries_identity');
            $table->dropColumn('port_key');
        });
        $schema->dropIfExists('port_names');
        $schema->dropIfExists('ports');
        $schema->dropIfExists('device_names');
        $schema->dropIfExists('devices');
    }
};
