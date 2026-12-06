<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('source', 32);          // journal, kindle, x, instagram
            $table->string('external_id');          // id in the source system
            $table->string('title')->nullable();    // journal title, book title…
            $table->text('body')->nullable();       // the text to resurface
            $table->text('note')->nullable();       // your own note on a highlight
            $table->string('author')->nullable();   // book author, @handle…
            $table->string('url', 2048)->nullable();
            $table->string('media_url', 2048)->nullable();
            $table->timestamp('original_at')->nullable(); // when you wrote/saved it
            $table->json('meta')->nullable();

            $table->unsignedInteger('times_shown')->default(0);
            $table->timestamp('last_shown_at')->nullable();
            $table->boolean('starred')->default(false);
            $table->boolean('hidden')->default(false);
            $table->timestamps();

            $table->unique(['source', 'external_id']);
            $table->index(['hidden', 'last_shown_at']);
        });

        // Small key/value store for sync cursors and OAuth tokens.
        Schema::create('sync_states', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_states');
        Schema::dropIfExists('items');
    }
};
