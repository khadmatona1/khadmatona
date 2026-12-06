<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ads Manager & Performance V1. Meta figures (campaigns, ads, daily insights)
 * are a local mirror refreshed by AdsSyncService; CRM figures come from
 * ads_prospects, which links each advertising prospect to the existing CRM
 * (lead / WhatsApp conversation) without duplicating them.
 *
 * Amounts are integer cents in the ad account's own currency; accounts carry
 * an fx_rate_to_mad used to report everything in DH.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ads_connections', function (Blueprint $table) {
            $table->id();
            $table->string('platform', 20)->default('meta')->unique();
            $table->string('business_id')->nullable();
            $table->string('business_name')->nullable();
            $table->text('access_token');
            $table->string('token_type', 10)->default('user'); // user | system
            $table->timestamp('token_expires_at')->nullable();
            $table->json('granted_scopes')->nullable();
            $table->json('declined_scopes')->nullable();
            $table->string('status', 20)->default('connected'); // connected | needs_reconnect | error
            $table->text('last_error')->nullable();
            $table->timestamp('last_synced_at')->nullable();
            $table->json('settings')->nullable();
            $table->foreignId('connected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('ads_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained('ads_connections')->cascadeOnDelete();
            $table->string('platform', 20)->default('meta');
            $table->string('external_id')->unique(); // act_123
            $table->string('name');
            $table->string('currency', 3)->default('MAD');
            $table->string('timezone')->nullable();
            $table->unsignedSmallInteger('account_status')->nullable();
            $table->unsignedBigInteger('spend_cap_cents')->nullable();
            $table->unsignedBigInteger('amount_spent_cents')->nullable();
            $table->decimal('fx_rate_to_mad', 12, 6)->default(1);
            $table->boolean('is_selected')->default(true);
            $table->timestamp('last_synced_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ads_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('connection_id')->constrained('ads_connections')->cascadeOnDelete();
            $table->string('type', 20); // page | instagram | whatsapp | pixel
            $table->string('external_id');
            $table->string('name');
            $table->json('meta')->nullable();
            $table->timestamps();
            $table->unique(['type', 'external_id']);
        });

        Schema::create('ads_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('ads_accounts')->cascadeOnDelete();
            $table->string('external_id')->nullable()->unique();
            $table->string('name');
            $table->string('objective', 40)->nullable();
            $table->string('status', 20)->default('PAUSED');
            $table->string('effective_status', 40)->nullable();
            $table->json('special_ad_categories')->nullable();
            $table->unsignedBigInteger('daily_budget_cents')->nullable();
            $table->unsignedBigInteger('lifetime_budget_cents')->nullable();
            $table->timestamp('start_time')->nullable();
            $table->timestamp('stop_time')->nullable();
            $table->string('service', 20)->nullable(); // sale | rental | management | short_stay
            $table->string('allocation', 20)->default('agency'); // agency | property | owner | service
            $table->foreignId('property_id')->nullable()->constrained('properties')->nullOnDelete();
            $table->boolean('created_in_app')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->index(['account_id', 'status']);
        });

        Schema::create('ads_adsets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('ads_campaigns')->cascadeOnDelete();
            $table->string('external_id')->nullable()->unique();
            $table->string('name');
            $table->string('status', 20)->default('PAUSED');
            $table->string('effective_status', 40)->nullable();
            $table->string('optimization_goal', 40)->nullable();
            $table->string('destination_type', 40)->nullable();
            $table->unsignedBigInteger('daily_budget_cents')->nullable();
            $table->unsignedBigInteger('lifetime_budget_cents')->nullable();
            $table->json('targeting')->nullable();
            $table->timestamp('start_time')->nullable();
            $table->timestamp('end_time')->nullable();
            $table->timestamps();
        });

        Schema::create('ads_ads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('adset_id')->nullable()->constrained('ads_adsets')->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained('ads_campaigns')->cascadeOnDelete();
            $table->string('external_id')->nullable()->unique();
            $table->string('name');
            $table->string('status', 20)->default('PAUSED');
            $table->string('effective_status', 40)->nullable();
            $table->string('creative_external_id')->nullable()->index();
            $table->string('creative_type', 20)->nullable(); // image | video | carousel | post | unknown
            $table->text('title')->nullable();
            $table->text('body')->nullable();
            $table->string('thumbnail_url', 2048)->nullable();
            $table->string('call_to_action', 40)->nullable();
            $table->json('review_feedback')->nullable();
            $table->timestamp('launched_at')->nullable();
            $table->timestamps();
        });

        Schema::create('ads_insights_daily', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained('ads_ads')->cascadeOnDelete();
            $table->foreignId('campaign_id')->constrained('ads_campaigns')->cascadeOnDelete();
            $table->date('date');
            $table->string('platform', 20)->default('all'); // publisher_platform breakdown
            $table->unsignedBigInteger('spend_cents')->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('reach')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedInteger('conversations')->default(0);
            $table->unsignedInteger('meta_leads')->default(0);
            $table->decimal('frequency', 8, 3)->nullable();
            $table->timestamps();
            $table->unique(['ad_id', 'date', 'platform']);
            $table->index(['campaign_id', 'date']);
        });

        Schema::create('ads_prospects', function (Blueprint $table) {
            $table->id();
            $table->string('phone', 20)->nullable()->unique(); // E.164, the dedup key
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('whatsapp_conversations')->nullOnDelete();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('platform', 20)->nullable(); // facebook | instagram | messenger | whatsapp | website
            $table->string('channel', 20)->default('whatsapp'); // whatsapp | lead_form | messenger | website | manual
            $table->timestamp('first_contact_at')->nullable();
            $table->timestamp('first_response_at')->nullable();
            // Attribution (last ad touch, 28 days) - null = "Non attribué".
            $table->foreignId('campaign_id')->nullable()->constrained('ads_campaigns')->nullOnDelete();
            $table->foreignId('ad_id')->nullable()->constrained('ads_ads')->nullOnDelete();
            $table->string('campaign_external_id')->nullable();
            $table->string('adset_external_id')->nullable();
            $table->string('ad_external_id')->nullable()->index();
            $table->string('creative_external_id')->nullable();
            $table->string('campaign_name')->nullable();
            $table->string('attribution_source', 20)->nullable(); // ctwa | lead_ads | utm | manual
            $table->string('attribution_ref')->nullable(); // ctwa_clid, leadgen_id, ...
            $table->timestamp('attributed_at')->nullable();
            // Qualification
            $table->string('status', 30)->default('new');
            $table->string('disqualification_reason', 30)->nullable();
            $table->json('qualification')->nullable();
            $table->string('service', 20)->nullable();
            $table->unsignedBigInteger('revenue_cents')->nullable();
            $table->timestamp('qualified_at')->nullable();
            $table->timestamp('appointment_at')->nullable();
            $table->timestamp('visited_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->json('capi_sent')->nullable();
            $table->timestamps();
            $table->index(['campaign_id', 'status']);
            $table->index(['assigned_user_id', 'status']);
            $table->index('first_contact_at');
        });

        Schema::create('ads_prospect_touches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prospect_id')->constrained('ads_prospects')->cascadeOnDelete();
            $table->string('source', 20); // ctwa | lead_ads | utm
            $table->string('ad_external_id')->nullable();
            $table->string('ref')->nullable();
            $table->string('headline')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->unique(['prospect_id', 'source', 'ref']);
        });

        Schema::create('ads_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('ads_campaigns')->cascadeOnDelete();
            $table->string('type', 20); // activate | budget
            $table->json('payload')->nullable();
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
        });

        Schema::create('ads_action_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 40);
            $table->string('subject_type', 20)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('summary');
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['ads_action_logs', 'ads_change_requests', 'ads_prospect_touches', 'ads_prospects', 'ads_insights_daily', 'ads_ads', 'ads_adsets', 'ads_campaigns', 'ads_assets', 'ads_accounts', 'ads_connections'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
