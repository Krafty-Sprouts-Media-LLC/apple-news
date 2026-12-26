<?php

/**
 * The plugin's tables: each article's standing on Apple News, the rules, and
 * the channel's sections.
 *
 * @package krafty-sprouts/apple-news
 *
 * @since   0.1.0
 *
 * @license GPL-2.0-or-later
 */

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('apple_news_articles', function (Blueprint $table): void {
            $table->string('item_id', 26)->primary();
            // Kept here because Teme no longer has it once the article is deleted for good.
            $table->string('title', 512)->default('');
            $table->string('apple_id', 64)->nullable()->unique();
            $table->string('revision', 64)->nullable();
            $table->text('address')->nullable();
            $table->string('state', 20)->default('not-sent')->index();
            $table->string('reason', 500)->nullable();
            $table->jsonb('left_out')->nullable();
            $table->string('checksum', 64)->nullable();
            $table->boolean('was_sent')->default(false);
            $table->boolean('removed_by_hand')->default(false);
            // Its first send found it not public, so it still goes when it is.
            $table->boolean('meant')->default(false);
            // Set just before a create leaves, and cleared by its answer.
            $table->timestampTz('creating_at')->nullable();
            $table->string('lock_token', 32)->nullable();
            $table->timestampTz('locked_until')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('updated_at')->index();
        });

        // One row: why Apple refused the connection the last time, or null.
        Schema::create('apple_news_connection', function (Blueprint $table): void {
            $table->smallInteger('id')->primary();
            $table->string('refused', 500)->nullable();
        });

        Schema::create('apple_news_rules', function (Blueprint $table): void {
            $table->string('id', 26)->primary();
            $table->integer('position')->default(10)->index();
            $table->jsonb('categories');
            $table->jsonb('tags');
            $table->string('section', 64)->nullable();
            $table->boolean('sponsored')->nullable();
            $table->boolean('ai')->nullable();
            $table->boolean('never')->default(false);
        });

        Schema::create('apple_news_sections', function (Blueprint $table): void {
            $table->string('id', 64)->primary();
            $table->string('name', 200);
            $table->boolean('is_default')->default(false);
        });
    }
};
