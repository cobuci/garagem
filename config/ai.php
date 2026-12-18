<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default AI Provider Names
    |--------------------------------------------------------------------------
    |
    | Here you may specify which of the AI providers below should be the
    | default for AI operations when no explicit provider is provided
    | for the operation. This should be any provider defined below.
    |
    */

    'default'                   => 'openai',
    'default_for_images'        => 'openai',
    'default_for_audio'         => 'openai',
    'default_for_transcription' => 'openai',
    'default_for_embeddings'    => 'openai',
    'default_for_reranking'     => 'cohere',

    // Text generation settings scoped to the Garagem chat agent.
    'agents' => [
        'garagem' => [
            'provider'         => env('GARAGEM_AGENT_PROVIDER', 'gemini'),
            'model'            => env('GARAGEM_AGENT_MODEL', 'gemini-3.6-flash'),
            'context_messages' => env('GARAGEM_AGENT_CONTEXT_MESSAGES', 24),
            'usd_brl_rate'     => (float) env('GARAGEM_AGENT_USD_BRL_RATE', 5.7256),
            'pricing'          => [
                'gemini-3.6-flash' => [
                    [
                        'effective_from'             => '2026-01-01',
                        'input_usd_per_million'      => 0.75,
                        'output_usd_per_million'     => 3.75,
                        'cache_read_usd_per_million' => 0.075,
                    ],
                    [
                        'effective_from'             => '2027-01-01',
                        'input_usd_per_million'      => 1.50,
                        'output_usd_per_million'     => 7.50,
                        'cache_read_usd_per_million' => 0.15,
                    ],
                ],
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    |
    | Below you may configure caching strategies for AI related operations
    | such as embedding generation. You are free to adjust these values
    | based on your application's available caching stores and needs.
    |
    */

    'caching' => [
        'embeddings' => [
            'cache' => false,
            'store' => env('CACHE_STORE', 'database'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | AI Providers
    |--------------------------------------------------------------------------
    |
    | Below are each of your AI providers defined for this application. Each
    | represents an AI provider and API key combination which can be used
    | to perform tasks like text, image, and audio creation via agents.
    |
    */

    'providers' => [
        'anthropic' => [
            'driver' => 'anthropic',
            'key'    => env('ANTHROPIC_API_KEY'),
            'url'    => env('ANTHROPIC_URL', 'https://api.anthropic.com/v1'),
        ],

        'azure' => [
            'driver'               => 'azure',
            'key'                  => env('AZURE_OPENAI_API_KEY'),
            'url'                  => env('AZURE_OPENAI_URL'),
            'api_version'          => env('AZURE_OPENAI_API_VERSION', '2025-04-01-preview'),
            'deployment'           => env('AZURE_OPENAI_DEPLOYMENT', 'gpt-4o'),
            'embedding_deployment' => env('AZURE_OPENAI_EMBEDDING_DEPLOYMENT', 'text-embedding-3-small'),
            'image_deployment'     => env('AZURE_OPENAI_IMAGE_DEPLOYMENT', 'gpt-image-1'),
            'store'                => env('AZURE_OPENAI_STORE', false),
        ],

        'bedrock' => [
            'driver'                          => 'bedrock',
            'region'                          => env('AWS_BEDROCK_REGION', 'us-east-1'),
            'key'                             => env('AWS_BEARER_TOKEN_BEDROCK'),
            'access_key_id'                   => env('AWS_ACCESS_KEY_ID'),
            'secret_access_key'               => env('AWS_SECRET_ACCESS_KEY'),
            'session_token'                   => env('AWS_SESSION_TOKEN'),
            'use_default_credential_provider' => env('AWS_USE_DEFAULT_CREDENTIALS', true),
            'assume_role'                     => [
                'arn'              => env('AWS_BEDROCK_ASSUME_ROLE_ARN'),
                'session_name'     => env('AWS_BEDROCK_ASSUME_ROLE_SESSION_NAME'),
                'duration_seconds' => env('AWS_BEDROCK_ASSUME_ROLE_DURATION_SECONDS'),
                'external_id'      => env('AWS_BEDROCK_ASSUME_ROLE_EXTERNAL_ID'),
            ],
        ],

        'cohere' => [
            'driver' => 'cohere',
            'key'    => env('COHERE_API_KEY'),
        ],

        'deepseek' => [
            'driver' => 'deepseek',
            'key'    => env('DEEPSEEK_API_KEY'),
        ],

        'eleven' => [
            'driver' => 'eleven',
            'key'    => env('ELEVENLABS_API_KEY'),
        ],

        'gemini' => [
            'driver' => 'gemini',
            'key'    => env('GEMINI_API_KEY'),
            'url'    => env('GEMINI_URL', 'https://generativelanguage.googleapis.com/v1beta/'),
            'models' => [
                'image' => [
                    'default' => env('GEMINI_IMAGE_MODEL', 'gemini-2.5-flash-image'),
                ],
            ],
        ],

        'groq' => [
            'driver' => 'groq',
            'key'    => env('GROQ_API_KEY'),
        ],

        'jina' => [
            'driver' => 'jina',
            'key'    => env('JINA_API_KEY'),
        ],

        'mistral' => [
            'driver' => 'mistral',
            'key'    => env('MISTRAL_API_KEY'),
        ],

        'ollama' => [
            'driver' => 'ollama',
            'key'    => env('OLLAMA_API_KEY', ''),
            'url'    => env('OLLAMA_URL', 'http://localhost:11434'),
        ],

        'openai' => [
            'driver' => 'openai',
            'key'    => env('OPENAI_API_KEY'),
            'url'    => env('OPENAI_URL', 'https://api.openai.com/v1'),
            'store'  => env('OPENAI_STORE', false),
            'models' => [
                'image' => [
                    'default' => env('OPENAI_IMAGE_MODEL', 'gpt-image-1-mini'),
                ],
            ],
        ],

        'openai-compatible' => [
            'driver' => 'openai-compatible',
            'url'    => env('OPENAI_COMPATIBLE_URL'),
            'key'    => env('OPENAI_COMPATIBLE_API_KEY'),
        ],

        'openrouter' => [
            'driver' => 'openrouter',
            'key'    => env('OPENROUTER_API_KEY'),
        ],

        'voyageai' => [
            'driver' => 'voyageai',
            'key'    => env('VOYAGEAI_API_KEY'),
        ],

        'xai' => [
            'driver' => 'xai',
            'key'    => env('XAI_API_KEY'),
        ],
    ],

];
