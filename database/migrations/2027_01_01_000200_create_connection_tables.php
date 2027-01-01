<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publisher_account_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('driver'); // awin, impact, cj, csv
            $table->string('auth_type'); // api_key, basic, oauth_client, csv
            $table->string('api_base_url')->nullable();
            $table->string('region')->nullable();
            $table->string('report_timezone')->default('UTC');
            $table->json('settings')->nullable(); // non-secret settings: publisher id, CSV mapping, default currency
            $table->string('status')->default('draft'); // draft, verified, error, expired
            $table->timestamp('last_verified_at')->nullable();
            $table->timestamp('last_success_at')->nullable();
            $table->text('last_error')->nullable();
            $table->string('health')->default('grey'); // green, amber, red, grey
            $table->string('health_reason')->nullable();
            $table->timestamps();
        });

        Schema::create('credentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->string('key'); // token, account_sid, auth_token, client_secret...
            $table->string('kind')->default('api_key'); // api_key, basic, oauth_client, access_token, refresh_token
            $table->text('ciphertext');
            $table->unsignedSmallInteger('key_version');
            $table->string('masked_hint', 16);
            $table->string('scopes')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->date('rotate_by')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->unique(['connection_id', 'key']);
            $table->timestamps();
        });

        Schema::create('sync_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->string('type'); // transactions, programs
            $table->string('cron')->default('15 2 * * *');
            $table->unsignedSmallInteger('window_days')->default(30);
            $table->json('cursor')->nullable();
            $table->boolean('paused')->default(false);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamp('next_run_at')->nullable();
            $table->unique(['connection_id', 'type']);
            $table->timestamps();
        });

        Schema::create('sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sync_job_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('status')->default('running'); // running, success, failed, partial, import
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
            $table->unsignedInteger('rows_in')->default(0);
            $table->unsignedInteger('rows_changed')->default(0);
            $table->unsignedInteger('error_count')->default(0);
            $table->text('message')->nullable();
            $table->timestamps();
        });

        Schema::create('error_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('sync_run_id')->nullable()->constrained()->nullOnDelete();
            $table->string('job_type')->nullable();
            $table->string('endpoint')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('code')->nullable();
            $table->text('message');
            $table->string('request_id')->nullable();
            $table->unsignedSmallInteger('retries')->default(0);
            $table->json('context')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('webhook_endpoints', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained()->cascadeOnDelete();
            $table->string('path_token', 64)->unique();
            $table->text('secret_ciphertext')->nullable();
            $table->unsignedSmallInteger('key_version')->nullable();
            $table->timestamp('last_received_at')->nullable();
            $table->timestamps();
        });

        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('webhook_endpoint_id')->constrained()->cascadeOnDelete();
            $table->json('headers')->nullable();
            $table->longText('raw_body')->nullable();
            $table->json('query')->nullable();
            $table->boolean('verified')->default(false);
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('alert_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('level'); // red, amber, info
            $table->string('title');
            $table->text('body')->nullable();
            $table->json('channels')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['alert_events', 'webhook_events', 'webhook_endpoints', 'error_logs', 'sync_runs', 'sync_jobs', 'credentials', 'connections'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
