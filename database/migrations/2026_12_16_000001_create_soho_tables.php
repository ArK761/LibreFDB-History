<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Detection of ports with an unknown small switch (SOHO) behind them.
 *  soho_nomac     link up, no MAC on the port (since = first time noticed by the plugin)
 *  soho_multiport ports whose description contains the "MultiPort" keyword (watched for NEW MACs, since = watching started)
 *  soho_ok        ports the administrator marked "in order" (no longer reported)
 */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        $s = Schema::connection($this->connection);
        $s->create('soho_nomac', function (Blueprint $table): void {
            $table->unsignedInteger('librenms_device_id');
            $table->string('port_key', 300);
            $table->unsignedInteger('librenms_port_id')->nullable();
            $table->string('switch_name', 128)->nullable();
            $table->string('port_name', 255)->nullable();
            $table->text('alias')->nullable();
            $table->unsignedBigInteger('speed')->nullable();   // bits per second
            $table->dateTime('since');
            $table->dateTime('checked_at');
            $table->primary(['librenms_device_id', 'port_key']);
        });
        $s->create('soho_multiport', function (Blueprint $table): void {
            $table->unsignedInteger('librenms_device_id');
            $table->string('port_key', 300);
            $table->unsignedInteger('librenms_port_id')->nullable();
            $table->string('switch_name', 128)->nullable();
            $table->string('port_name', 255)->nullable();
            $table->text('alias')->nullable();
            $table->dateTime('since');
            $table->dateTime('checked_at');
            $table->primary(['librenms_device_id', 'port_key']);
        });
        $s->create('soho_ok', function (Blueprint $table): void {
            $table->unsignedInteger('librenms_device_id');
            $table->string('port_key', 300);
            $table->string('kind', 8);                          // nomac / multi
            $table->dateTime('created_at');
            $table->primary(['librenms_device_id', 'port_key', 'kind']);
        });
    }

    public function down(): void
    {
        foreach (['soho_ok', 'soho_multiport', 'soho_nomac'] as $t) {
            Schema::connection($this->connection)->dropIfExists($t);
        }
    }
};
