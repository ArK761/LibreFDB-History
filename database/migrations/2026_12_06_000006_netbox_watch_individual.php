<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Individual settings of a watched object / MAC: own interval (minutes, NULL = global) and own end (custom = 1). */
return new class extends Migration
{
    protected $connection = 'librefdb';

    public function up(): void
    {
        foreach (['netbox_watch', 'netbox_watch_mac'] as $t) {
            Schema::connection($this->connection)->table($t, function (Blueprint $table): void {
                $table->unsignedSmallInteger('every')->nullable();
                $table->boolean('custom')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['netbox_watch', 'netbox_watch_mac'] as $t) {
            Schema::connection($this->connection)->table($t, function (Blueprint $table): void {
                $table->dropColumn(['every', 'custom']);
            });
        }
    }
};
