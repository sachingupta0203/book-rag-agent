<?php

/*
|--------------------------------------------------------------------------
| RAG settings
|--------------------------------------------------------------------------
| Every knob you will want to play with while learning lives here, so you
| can change one thing, re-run `php artisan book:eval`, and see the effect.
*/

return [

    'embeddings' => [
        // openai | ollama | fake (fake = offline, word-hash vectors, not semantic)
        'driver' => env('RAG_EMBEDDINGS_DRIVER', 'openai'),

        // Must match the model: text-embedding-3-small = 1536, nomic-embed-text = 768.
        // The chunks table is created with this size, so changing it means re-migrating.
        'dimensions' => (int) env('RAG_EMBEDDING_DIMENSIONS', 1536),

        // How many chunks to send per API call while ingesting.
        'batch_size' => (int) env('RAG_EMBEDDING_BATCH', 64),

        'openai' => [
            'key' => env('OPENAI_API_KEY'),
            'model' => env('OPENAI_EMBEDDING_MODEL', 'text-embedding-3-small'),
            'url' => env('OPENAI_EMBEDDING_URL', 'https://api.openai.com/v1/embeddings'),
        ],

        'ollama' => [
            'url' => env('OLLAMA_URL', 'http://localhost:11434'),
            'model' => env('OLLAMA_EMBEDDING_MODEL', 'nomic-embed-text'),
        ],
    ],

    'chat' => [
        // anthropic | ollama | fake
        'driver' => env('RAG_CHAT_DRIVER', 'anthropic'),

        'max_tokens' => (int) env('RAG_MAX_TOKENS', 1024),

        'anthropic' => [
            'key' => env('ANTHROPIC_API_KEY'),
            // Cheap model for "book" mode, optionally a stronger one for "beyond" mode.
            'model' => env('ANTHROPIC_MODEL', 'claude-haiku-5-5'),
            'beyond_model' => env('ANTHROPIC_BEYOND_MODEL', env('ANTHROPIC_MODEL', 'claude-haiku-5-5')),
            'url' => env('ANTHROPIC_URL', 'https://api.anthropic.com/v1/messages'),
            'version' => '2023-06-01',
        ],

        'ollama' => [
            'url' => env('OLLAMA_URL', 'http://localhost:11434'),
            'model' => env('OLLAMA_CHAT_MODEL', 'llama3.1:8b'),
        ],
    ],

    'chunking' => [
        'target_tokens' => (int) env('RAG_CHUNK_TOKENS', 600),
        'overlap_tokens' => (int) env('RAG_CHUNK_OVERLAP', 100),
        // Rough rule of thumb for English text. Good enough for sizing chunks.
        'chars_per_token' => 4,
        // A line matching this starts a new chapter; chunks never cross chapters.
        'chapter_pattern' => env('RAG_CHAPTER_PATTERN', '/^\s*(chapter|part)\s+([0-9]+|[ivxlc]+|[a-z]+)\b.*$/i'),
    ],

    'retrieval' => [
        'top_k' => (int) env('RAG_TOP_K', 5),
        // Cosine distance (0 = identical, 2 = opposite). Chunks further than this are dropped.
        // null = keep the top_k whatever their distance.
        'max_distance' => env('RAG_MAX_DISTANCE') !== null ? (float) env('RAG_MAX_DISTANCE') : null,
    ],

    // Used only to log an estimated cost per question. Check the providers' pricing pages.
    'pricing' => [
        'usd_to_inr' => (float) env('RAG_USD_TO_INR', 95),
        'embedding_per_mtok' => (float) env('RAG_PRICE_EMBEDDING', 0.02),
        'input_per_mtok' => (float) env('RAG_PRICE_INPUT', 0.10),
        'output_per_mtok' => (float) env('RAG_PRICE_OUTPUT', 0.50),
    ],

    // Optional HTTP basic auth for the whole site (see App\Http\Middleware\BasicAuth).
    'basic_auth' => [
        'user' => env('APP_BASIC_AUTH_USER'),
        'password' => env('APP_BASIC_AUTH_PASSWORD'),
    ],
];
