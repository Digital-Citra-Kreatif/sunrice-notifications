<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sn_rules', function (Blueprint $t) {
            $t->char('scope', 64);
            $t->string('key', 130);
            $t->longText('settings');
            $t->primary(['scope', 'key']);
        });
        Schema::create('sn_deliveries', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->char('scope', 64);
            $t->char('fingerprint', 64)->unique();
            $t->string('event', 120);
            $t->string('status', 20);
            $t->longText('payload')->nullable();
            $t->timestamps();
            $t->index(['scope', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sn_deliveries');
        Schema::dropIfExists('sn_rules');
    }
};
