<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Short names: MySQL limits identifiers to 64 characters.
    private const INDEXES = [
        'member_messages_inbox_idx' => ['recipient_user_id', 'recipient_deleted_at', 'created_at'],
        'member_messages_sent_idx' => ['sender_id', 'sender_deleted_at', 'created_at'],
    ];

    public function up(): void
    {
        // A first run on MySQL could stop after creating the table (DDL is not rolled back);
        // in that case only add what is missing.
        if (Schema::hasTable('member_messages')) {
            foreach (self::INDEXES as $name => $columns) {
                if (! Schema::hasIndex('member_messages', $name)) {
                    Schema::table('member_messages', fn (Blueprint $table) => $table->index($columns, $name));
                }
            }

            return;
        }

        Schema::create('member_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            // team | member | church | event
            $table->string('recipient_type', 20);
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('recipient_ref_id')->nullable();
            $table->string('recipient_label', 190);
            $table->string('recipient_email', 190)->nullable();
            $table->foreignId('reply_to_id')->nullable()->constrained('member_messages')->nullOnDelete();
            $table->string('subject', 190);
            $table->text('body');
            $table->timestamp('emailed_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('sender_deleted_at')->nullable();
            $table->timestamp('recipient_deleted_at')->nullable();
            $table->timestamps();

            foreach (self::INDEXES as $name => $columns) {
                $table->index($columns, $name);
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_messages');
    }
};
