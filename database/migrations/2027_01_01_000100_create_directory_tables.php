<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('networks', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('type')->default('network'); // network, in_house, marketplace
            $table->string('website')->nullable();
            $table->string('signup_url')->nullable();
            $table->string('docs_url')->nullable();
            $table->string('tracking_platform')->nullable();
            $table->unsignedSmallInteger('cookie_days')->nullable();
            $table->string('commission_model')->nullable(); // CPS, CPA, CPL
            $table->json('payout_methods')->nullable();
            $table->decimal('payout_min', 12, 2)->nullable();
            $table->string('payout_currency', 3)->nullable();
            $table->string('payment_schedule')->nullable();
            $table->json('auth_types')->nullable(); // api_key, basic, oauth_client, oauth_code, csv
            $table->boolean('has_product_feed')->default(false);
            $table->boolean('has_webhooks')->default(false);
            $table->string('driver')->nullable(); // adapter key when the system can connect
            $table->text('application_requirements')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('network_countries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            $table->string('country_code', 2);
            $table->string('role')->default('publisher_allowed'); // publisher_allowed, traffic_paid
            $table->unique(['network_id', 'country_code', 'role']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('category_network', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'network_id']);
        });

        Schema::create('network_category_maps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            $table->string('external_category');
            $table->foreignId('category_id')->nullable()->constrained()->nullOnDelete();
            $table->unique(['network_id', 'external_category']);
        });

        Schema::create('rate_limit_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->constrained()->cascadeOnDelete();
            $table->string('endpoint_group')->default('general');
            $table->unsignedInteger('max_requests');
            $table->unsignedInteger('window_seconds');
            $table->string('source')->default('docs'); // docs, headers, manual
            $table->unique(['network_id', 'endpoint_group']);
            $table->timestamps();
        });

        Schema::create('publisher_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('network_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('status')->default('not_applied'); // not_applied, applied, approved, rejected, closed
            $table->string('external_account_id')->nullable();
            $table->date('applied_at')->nullable();
            $table->date('approved_at')->nullable();
            $table->date('reminder_at')->nullable();
            $table->string('manager_contact')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['publisher_accounts', 'rate_limit_rules', 'network_category_maps', 'category_network', 'categories', 'network_countries', 'networks'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
