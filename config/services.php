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
    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
    ],

    /*
     * Keys for the old-database export commands (export:old-teachers-*,
     * export:training-experiences). Read through config, never env(): the
     * deploy runs config:cache, after which env() outside config/ returns null
     * and every command reported "No AI API key found" on the live server.
     */
    'ai' => [
        'anthropic' => env('ANTHROPIC_API_KEY'),
        'groq' => env('GROQ_API_KEY'),
        'gemini' => env('GEMINI_API_KEY'),
        'openrouter' => env('OPENROUTER_API_KEY'),
        'deepseek' => env('DEEPSEEK_API_KEY'),
        'vertex' => [
            'key_path' => env('VERTEX_AI_KEY_PATH'),
            'project_id' => env('VERTEX_AI_PROJECT_ID', 'gen-lang-client-0766965418'),
            'region' => env('VERTEX_AI_REGION', 'us-central1'),
        ],
        // Only process teachers with an assigned department, to save tokens.
        'process_only_assigned_department' => (bool) env('AI_PROCESS_ONLY_ASSIGNED_DEPARTMENT', false),
    ],

    // Shows the Data Migration tab under System Settings.
    'show_data_migration_tab' => (bool) env('SHOW_DATA_MIGRATION_TAB', false),

    'diu_contacts_api' => env('DIU_CONTACTS_API', 'https://webbackend.daffodilvarsity.edu.bd/api/v1/public/department'),

    'integration' => [
        /*
         * Hosts the Integration Mapping screen may fetch from even though they
         * sit on a private network. Everything else resolving to a private or
         * reserved address is refused, so an operator cannot point the server at
         * internal services or a cloud metadata endpoint and read the response.
         *
         * The application's own host is always permitted, which is what lets the
         * default localhost integration URL keep working in development.
         *
         * Comma-separated, e.g. INTEGRATION_ALLOWED_HOSTS=erp.internal,10.0.0.5
         */
        'allowed_hosts' => array_filter(
            array_map('trim', explode(',', (string) env('INTEGRATION_ALLOWED_HOSTS', ''))),
        ),
    ],

];
