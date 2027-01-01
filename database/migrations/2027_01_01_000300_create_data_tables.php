<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('name');
            $table->string('status')->nullable();
            $table->string('website')->nullable();
            $table->string('country', 2)->nullable();
            $table->json('raw')->nullable();
            $table->unique(['connection_id', 'external_id']);
            $table->timestamps();
        });

        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');
            $table->string('program_name')->nullable();
            $table->string('site')->nullable();
            $table->string('sub_id')->nullable();
            $table->decimal('sale_amount', 14, 4)->nullable();
            $table->decimal('commission', 14, 4);
            $table->string('currency', 3);
            $table->decimal('fx_rate', 18, 8)->nullable();
            $table->decimal('commission_reporting', 14, 4)->nullable();
            $table->string('reporting_currency', 3)->nullable();
            $table->string('status'); // pending, approved, reversed, paid
            $table->timestamp('event_at');
            $table->json('raw')->nullable();
            $table->unique(['connection_id', 'external_id']);
            $table->index(['network_id', 'event_at']);
            $table->index('status');
            $table->timestamps();
        });

        Schema::create('fx_rates', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('base', 3);
            $table->string('quote', 3);
            $table->decimal('rate', 18, 8);
            $table->string('source')->default('manual'); // ecb, manual
            $table->unique(['date', 'base', 'quote']);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fx_rates');
        Schema::dropIfExists('transactions');
        Schema::dropIfExists('programs');
    }
};
