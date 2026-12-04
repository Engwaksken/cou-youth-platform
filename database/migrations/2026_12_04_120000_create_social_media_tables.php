<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // COU Youth's own social media handles, managed from the CMS.
        if (! Schema::hasTable('social_accounts')) {
            Schema::create('social_accounts', function (Blueprint $table): void {
                $table->id();
                $table->string('platform', 30);
                $table->string('name', 120);
                $table->string('handle', 120)->nullable();
                $table->string('profile_url', 500)->nullable();
                // Access tokens, encrypted by the model.
                $table->longText('credentials')->nullable();
                $table->json('settings')->nullable();
                $table->boolean('is_active')->default(true);
                $table->boolean('show_in_footer')->default(true);
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamp('verified_at')->nullable();
                $table->string('last_error', 1000)->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['platform', 'is_active']);
            });
        }

        // One message written once, published to several accounts.
        if (! Schema::hasTable('social_posts')) {
            Schema::create('social_posts', function (Blueprint $table): void {
                $table->id();
                $table->text('body');
                $table->string('link_url', 2048)->nullable();
                $table->string('image_path')->nullable();
                // sha1 of the normalised text + link: the same message is never sent twice to one account.
                $table->char('content_hash', 40)->index();
                // The news story or event being shared, if any.
                $table->string('source_type', 30)->nullable();
                $table->unsignedBigInteger('source_id')->nullable();
                $table->string('status', 20)->default('draft');
                $table->timestamp('scheduled_at')->nullable();
                $table->timestamp('published_at')->nullable();
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index(['status', 'scheduled_at']);
                $table->index(['source_type', 'source_id']);
            });
        }

        // Where each post goes, and what happened there.
        if (! Schema::hasTable('social_post_targets')) {
            Schema::create('social_post_targets', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('social_post_id')->constrained()->cascadeOnDelete();
                $table->foreignId('social_account_id')->constrained()->cascadeOnDelete();
                $table->string('status', 20)->default('queued');
                $table->string('external_id', 190)->nullable();
                $table->string('external_url', 500)->nullable();
                $table->string('error', 1000)->nullable();
                $table->unsignedSmallInteger('attempts')->default(0);
                $table->timestamp('published_at')->nullable();
                $table->timestamps();

                $table->unique(['social_post_id', 'social_account_id']);
                $table->index(['social_account_id', 'status']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('social_post_targets');
        Schema::dropIfExists('social_posts');
        Schema::dropIfExists('social_accounts');
    }
};
