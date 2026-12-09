<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Search index. Message bodies are encrypted at rest, so a separate tsvector
// column is maintained server-side at write time to support fast full-text
// search (target < 2s on 500k rows) without exposing plaintext bodies.
return new class extends Migration
{
    public function up(): void
    {
        // Postgres tsvector column for full-text search. Added via native SQL
        // because Laravel's schema grammar has no tsvector column type.
        DB::statement('ALTER TABLE messages ADD COLUMN search_vector tsvector');

        DB::statement('CREATE INDEX messages_search_vector_idx ON messages USING GIN (search_vector)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS messages_search_vector_idx');
        DB::statement('ALTER TABLE messages DROP COLUMN IF EXISTS search_vector');
    }
};
