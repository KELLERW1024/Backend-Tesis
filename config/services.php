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
    'openai' => [
        'key' => env('OPENAI_API_KEY'),

        'validation_model' => env('OPENAI_VALIDATION_MODEL', 'gpt-4.1'),
        'generation_model' => env('OPENAI_GENERATION_MODEL', 'gpt-4.1'),
        'structure_model' => env('OPENAI_STRUCTURE_MODEL', 'gpt-4.1'),
        'assistant_opening_model' => env('OPENAI_ASSISTANT_OPENING_MODEL', 'gpt-4.1'),
        'suggestion_model' => env('OPENAI_SUGGESTION_MODEL', 'gpt-4.1'),
        'financial_model' => env('OPENAI_FINANCIAL_MODEL', 'gpt-4.1'),
        // Tareas que el código controla (las cifras y el contenido se verifican)
        'results_text_model' => env('OPENAI_RESULTS_TEXT_MODEL', 'gpt-4.1-mini'),
        'table_template_model' => env('OPENAI_TABLE_TEMPLATE_MODEL', 'gpt-4.1-mini'),
        // Figuras (organigrama, Canvas…): la IA solo reparte el texto y el código verifica cada elemento
        'figure_model' => env('OPENAI_FIGURE_MODEL', 'gpt-4.1-mini'),
        // no se puede verificar del todo en código; el mini alteraba datos del estudiante para que cuadren
        'modification_model' => env('OPENAI_MODIFICATION_MODEL', 'gpt-4.1'),
        // financiero, con todas las cifras del motor, con el modelo completo
        // Revisión de los capítulos I a VI: con el modelo completo, el mini marcaba observaciones falsas ("no se adjunta
        // la encuesta", "estudio previo") y se le escapaban contradicciones. Es una llamada por capítulo
        'review_model' => env('OPENAI_REVIEW_MODEL', 'gpt-4.1'),
        'review_financial_model' => env('OPENAI_REVIEW_FINANCIAL_MODEL', 'gpt-4.1'),
        // Resumen de cada capítulo: es la memoria que usan la validación, la redacción y la revisión de los capítulos
        // siguientes; resume mucho texto a la vez, donde el mini omite o mezcla datos. Una llamada por capítulo
        'consolidation_model' => env('OPENAI_CONSOLIDATION_MODEL', 'gpt-4.1'),
    ],
    'mercadopago' => [
        'access_token' => env('MP_ACCESS_TOKEN'),
        'public_key' => env('MP_PUBLIC_KEY'),
    ],
    'replicate' => [
        'token' => env('REPLICATE_API_TOKEN'),
    ],

    // Búsqueda de fuentes para las referencias ("Agregar fuente" → "Buscar")
    'sources' => [
        'daily_limit' => (int) env('SOURCES_DAILY_LIMIT', 20),
        'search_model' => env('SOURCES_SEARCH_MODEL', 'gpt-5-mini'),
        'official_domains' => [
            'gob.pe',
            'inei.gob.pe',
            'bcrp.gob.pe',
            'sunat.gob.pe',
            'produce.gob.pe',
            'minsa.gob.pe',
            'dge.gob.pe',
            'datosabiertos.gob.pe',
            'mincetur.gob.pe',
            'midagri.gob.pe',
        ],
    ],
];
