<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Installation ports (e.g. where technicians set up PCs): marked by the user, one row per marking PERIOD (unmarking
 * only closes it - nothing is ever deleted). install_cases: every completely new MAC on such a port during a period,
 * with the time it was seen elsewhere in the network (also a sibling MAC of the same NetBox object) and in NetBox.
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('install_ports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('librenms_device_id');
            $table->string('port_key', 300);
            $table->unsignedInteger('librenms_port_id')->nullable();
            $table->string('switch_name', 255);
            $table->string('port_name', 255);
            $table->text('port_alias')->nullable();
            $table->dateTime('marked_from');
            $table->dateTime('marked_to')->nullable(); // NULL = watched now
            $table->index(['librenms_device_id', 'port_key']);
        });

        Schema::connection($this->connection)->create('install_cases', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('install_port_id')->index();
            $table->char('mac_address', 12);
            $table->string('vendor', 128)->nullable();
            $table->dateTime('seen_at');                  // first seen on the installation port
            $table->dateTime('deadline');
            $table->dateTime('elsewhere_at')->nullable(); // first seen at another place
            $table->char('elsewhere_mac', 12)->nullable(); // the MAC seen there (this one or a sibling of the same NetBox object)
            $table->string('elsewhere_place', 500)->nullable();
            $table->dateTime('netbox_at')->nullable();    // first found in the NetBox index
            $table->string('netbox_name', 255)->nullable();
            $table->string('netbox_url', 500)->nullable();
            $table->dateTime('checked_at')->nullable();
            $table->unique(['install_port_id', 'mac_address']);
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('install_cases');
        Schema::connection($this->connection)->dropIfExists('install_ports');
    }
};
