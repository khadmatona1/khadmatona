<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // WhatsApp Business via Meta's Cloud API - see
    // App\Modules\WhatsApp\Infrastructure\MetaCloudApiGateway. Every value is
    // optional: with no access_token/phone_number_id the module stays inert
    // and GET /api/v1/whatsapp/status reports "not configured" (nothing
    // errors). Full setup notes live in .env.example.
    'whatsapp' => [
        // Permanent System User token (or a temporary token while testing).
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        // The Phone Number ID (NOT the phone number itself) from the Meta
        // developer console's WhatsApp > API Setup page.
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        // WhatsApp Business Account ID - only needed to list approved templates.
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        // App Secret (App settings > Basic): verifies webhook signatures.
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        // Any string you choose; must equal what you type in Meta's webhook
        // config so Meta's subscription handshake is accepted.
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
        'api_version' => env('WHATSAPP_API_VERSION', 'v21.0'),
        // Template used to open a conversation when none is specified.
        // "hello_world"/"en_US" is the pre-approved template every account has.
        'default_template' => env('WHATSAPP_DEFAULT_TEMPLATE', 'hello_world'),
        'default_template_language' => env('WHATSAPP_DEFAULT_TEMPLATE_LANGUAGE', 'en_US'),
        // Template used by App\Modules\PropertyAlert to notify a saved
        // search's contact of a new matching property - must be created
        // and approved in Meta Business Manager separately; until then
        // sends simply fail gracefully like everything else here.
        'alert_template' => env('WHATSAPP_ALERT_TEMPLATE', 'property_alert_match'),
        // Template used by App\Modules\Visit to confirm a booked visit -
        // same "not approved yet = graceful no-op" story as alert_template.
        'visit_confirmation_template' => env('WHATSAPP_VISIT_CONFIRMATION_TEMPLATE', 'visit_confirmation'),
        // Template that sends a guest the link of their stay contract when they haven't written
        // in the last 24h. Body: {{1}} name, {{2}} property, {{3}} dates, {{4}} link. Empty = not
        // used: the link then goes by e-mail and the team sends it from their own WhatsApp.
        'stay_contract_template' => env('WHATSAPP_STAY_CONTRACT_TEMPLATE'),
        'stay_contract_template_language' => env('WHATSAPP_STAY_CONTRACT_TEMPLATE_LANGUAGE', 'fr'),
        // Public HTTPS origin used ONLY to display the webhook URL to paste
        // into Meta (ngrok in dev, your domain in production). Falls back to
        // APP_URL. Meta's signature is body-based, so this is never verified.
        'webhook_base_url' => env('WHATSAPP_WEBHOOK_BASE_URL'),
        // Global switch for the AutoReplyStrategy (AI) hook - see
        // App\Modules\WhatsApp\Domain\Contracts\AutoReplyStrategy.
        'ai_enabled' => (bool) env('WHATSAPP_AI_ENABLED', false),
        // The lead bot (App\Modules\WhatsApp\Application\LeadBot): asks a new
        // customer buy/rent, type, area, budget and name with buttons, then
        // follows up if they go quiet. Built to stay FREE: Meta click-to-
        // WhatsApp ad leads are free for 72h, other leads use the monthly free
        // tier of service messages and the bot stops before going past it.
        'lead_bot' => [
            'enabled' => (bool) env('WHATSAPP_LEAD_BOT_ENABLED', false),
            // Meta gives 1,000 free service messages per number per month; keep a margin.
            'free_monthly_limit' => (int) env('WHATSAPP_FREE_MONTHLY_LIMIT', 900),
            // Optional approved template (no variables) for the day-2 follow-up
            // of Meta ad leads, sent only while their free window is open.
            // Empty = a "Reporté" task for the commercial instead.
            'followup_template' => env('WHATSAPP_FOLLOWUP_TEMPLATE'),
            'followup_template_language' => env('WHATSAPP_FOLLOWUP_TEMPLATE_LANGUAGE', 'ar'),
            // No reminders at night (local time).
            // Morocco is UTC+1 except during Ramadan (a fixed offset avoids stale tz databases).
            'timezone' => env('WHATSAPP_LEAD_BOT_TIMEZONE', '+01:00'),
            'quiet_from' => (int) env('WHATSAPP_LEAD_BOT_QUIET_FROM', 21),
            'quiet_until' => (int) env('WHATSAPP_LEAD_BOT_QUIET_UNTIL', 9),
            // Office hours (local): outside them the bot's thanks says "we call you in the morning".
            'office_opens' => (int) env('WHATSAPP_LEAD_BOT_OFFICE_OPENS', 9),
            'office_closes' => (int) env('WHATSAPP_LEAD_BOT_OFFICE_CLOSES', 19),
            // "always" = greets every new customer; "evening" = only outside office hours.
            'hours' => env('WHATSAPP_LEAD_BOT_HOURS', 'always'),
        ],
        // The AI agent (App\Modules\WhatsApp\Application\Agent): answers new
        // leads like a person (Claude), understands voice notes (ElevenLabs
        // speech-to-text) and photos, sends listing photos and books visits.
        // PAID per use, so it stops for the month at a hard cap (MAD) set on
        // the dashboard's "Bot WhatsApp" page, then the free lead bot takes over.
        'ai_agent' => [
            'model' => env('WHATSAPP_AI_MODEL', 'claude-opus-5-5'),
            'monthly_cap_mad' => (int) env('WHATSAPP_AI_MONTHLY_CAP_MAD', 200),
            'usd_to_mad' => (float) env('WHATSAPP_AI_USD_TO_MAD', 10.0),
            // Waits this long after a message so several messages in a row get one answer.
            'debounce_seconds' => (int) env('WHATSAPP_AI_DEBOUNCE_SECONDS', 6),
            // The agent's first answer to a customer (new lead, or a chat nobody answered)
            // comes after this many minutes: evening/night, office hours.
            'takeover_minutes_evening' => (int) env('WHATSAPP_AI_TAKEOVER_MINUTES_EVENING', 5),
            'takeover_minutes_office' => (int) env('WHATSAPP_AI_TAKEOVER_MINUTES_OFFICE', 15),
            // Estimated speech-to-text price, counted in the monthly cap.
            'stt_usd_per_minute' => (float) env('WHATSAPP_AI_STT_USD_PER_MINUTE', 0.01),
        ],
    ],

    // Claude (the WhatsApp AI agent). Empty = the agent stays off.
    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
    ],

    // ElevenLabs speech-to-text for WhatsApp voice notes. Empty = voice notes go to a human.
    'elevenlabs' => [
        'api_key' => env('ELEVENLABS_API_KEY'),
        'stt_model' => env('ELEVENLABS_STT_MODEL', 'scribe_v3'),
        'tts_model' => env('ELEVENLABS_TTS_MODEL', 'eleven_v3'),
        'tts_format' => env('ELEVENLABS_TTS_FORMAT', 'opus_48000_32'),
        'voice_id' => env('ELEVENLABS_VOICE_ID'),
    ],

    // Facebook Page + Instagram publishing - see
    // App\Modules\SocialPublishing\Infrastructure\MetaGraphApiClient. Optional:
    // without app_id/app_secret the connect flow reports "not configured" and
    // nothing else changes. Tokens are NOT here - they come from the Admin's
    // Facebook login and are stored encrypted in social_accounts.
    'meta_social' => [
        'app_id' => env('META_SOCIAL_APP_ID'),
        'app_secret' => env('META_SOCIAL_APP_SECRET'),
        'api_version' => env('META_SOCIAL_API_VERSION', 'v26.0'),
        // Facebook Login for Business configuration; when set it replaces `scopes`.
        'login_config_id' => env('META_SOCIAL_LOGIN_CONFIG_ID'),
        'scopes' => env('META_SOCIAL_SCOPES', 'pages_show_list,pages_read_engagement,pages_manage_posts,instagram_basic,instagram_content_publish,business_management'),
        // Defaults to {FRONTEND_URL}/dashboard/settings/social/callback.
        'redirect_uri' => env('META_SOCIAL_REDIRECT_URI'),
        // Ads Manager Lead Ads webhook (/api/v1/webhooks/meta-ads) handshake token.
        'webhook_verify_token' => env('META_ADS_WEBHOOK_VERIFY_TOKEN'),
        // Ads Manager Facebook Login permissions (comma separated); see MetaAdsClient::scopes().
        'ads_scopes' => env('META_ADS_SCOPES'),
    ],

    // Ads Manager - Google Ads API (REST) - see
    // App\Modules\AdsManager\Infrastructure\GoogleAdsClient. Optional: without
    // client_id / client_secret the Google card reports "not configured". The
    // API access level now belongs to the Google Cloud project of the OAuth
    // client; developer_token is optional (legacy, ignored by Google). The refresh token comes from the Admin's Google login and is
    // stored encrypted in ads_connections (platform = google).
    'google_ads' => [
        'client_id' => env('GOOGLE_ADS_CLIENT_ID'),
        'client_secret' => env('GOOGLE_ADS_CLIENT_SECRET'),
        'developer_token' => env('GOOGLE_ADS_DEVELOPER_TOKEN'),
        // Manager (MCC) account id, digits only. Optional: only for access through an MCC.
        'login_customer_id' => env('GOOGLE_ADS_LOGIN_CUSTOMER_ID'),
        'api_version' => env('GOOGLE_ADS_API_VERSION', 'v26'),
        // Defaults to {FRONTEND_URL}/dashboard/ads/connections/google/callback.
        'redirect_uri' => env('GOOGLE_ADS_REDIRECT_URI'),
    ],

    // Ads Manager - TikTok API for Business (Marketing API) - see
    // App\Modules\AdsManager\Infrastructure\TikTokAdsClient. Optional: without
    // app_id / secret the TikTok card reports "not configured". The access token
    // comes from the advertiser authorization, stored encrypted (platform = tiktok).
    'tiktok_ads' => [
        'app_id' => env('TIKTOK_ADS_APP_ID'),
        'secret' => env('TIKTOK_ADS_SECRET'),
        'api_version' => env('TIKTOK_ADS_API_VERSION', 'v1.3'),
        // Defaults to {FRONTEND_URL}/dashboard/ads/connections/tiktok/callback.
        'redirect_uri' => env('TIKTOK_ADS_REDIRECT_URI'),
    ],

    // Homepage "Nos clients parlent de nous" testimonials section - see
    // App\Modules\Reviews\Infrastructure\GooglePlacesReviewsProvider.
    'google_places' => [
        'api_key' => env('GOOGLE_PLACES_API_KEY'),
        'place_id' => env('GOOGLE_PLACE_ID'),
    ],

];
