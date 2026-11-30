<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Answers from NetBox per MAC (read only lookups), so NetBox is not asked again and again. */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        Schema::connection($this->connection)->create('netbox_cache', function (Blueprint $table): void {
            $table->char('mac_address', 12)->primary();
            $table->json('matches');                 // [] = not found in NetBox
            $table->dateTime('fetched_at')->index();
        });
    }

    public function down(): void
    {
        Schema::connection($this->connection)->dropIfExists('netbox_cache');
    }
};
