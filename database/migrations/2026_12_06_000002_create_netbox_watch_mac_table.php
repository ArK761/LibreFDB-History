<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* MACs not yet in NetBox searched BY MAC (GET only) after an FDB change, until the next full NetBox refresh. */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('netbox_watch_mac', function (Blueprint $table): void {
            $table->char('mac_address', 12)->primary();
            $table->string('reason', 32);
            $table->dateTime('since');
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('netbox_watch_mac');
    }
};
