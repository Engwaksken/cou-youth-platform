<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Event tickets (a code per registration, scanned at the door), records of the messages sent
 * to each participant, and photos/videos from an event that attendees can download.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_registrations', function (Blueprint $table): void {
            if (! Schema::hasColumn('event_registrations', 'ticket_code')) {
                $table->string('ticket_code', 16)->nullable()->unique();
            }
            if (! Schema::hasColumn('event_registrations', 'checked_in_by')) {
                $table->foreignId('checked_in_by')->nullable()->constrained('users')->nullOnDelete();
            }
            foreach (['confirmation_sent_at', 'attendance_notice_sent_at', 'thank_you_sent_at'] as $column) {
                if (! Schema::hasColumn('event_registrations', $column)) {
                    $table->timestamp($column)->nullable();
                }
            }
        });

        // Existing registrations get a ticket too.
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        DB::table('event_registrations')->whereNull('ticket_code')->orderBy('id')->each(function ($row) use ($alphabet): void {
            do {
                $code = '';
                for ($i = 0; $i < 8; $i++) {
                    $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
                }
            } while (DB::table('event_registrations')->where('ticket_code', $code)->exists());
            DB::table('event_registrations')->where('id', $row->id)->update(['ticket_code' => $code]);
        });

        if (! Schema::hasColumn('events', 'thank_you_sent_at')) {
            Schema::table('events', function (Blueprint $table): void {
                $table->timestamp('thank_you_sent_at')->nullable();
            });
        }

        if (! Schema::hasTable('event_media')) {
            Schema::create('event_media', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('event_id')->constrained()->cascadeOnDelete();
                $table->string('type', 10); // image | video
                $table->string('path');
                $table->string('original_name')->nullable();
                $table->string('mime', 100)->nullable();
                $table->unsignedBigInteger('size')->default(0);
                $table->string('caption', 200)->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['event_id', 'type']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('event_media');

        if (Schema::hasColumn('events', 'thank_you_sent_at')) {
            Schema::table('events', fn (Blueprint $table) => $table->dropColumn('thank_you_sent_at'));
        }

        Schema::table('event_registrations', function (Blueprint $table): void {
            if (Schema::hasColumn('event_registrations', 'checked_in_by')) {
                $table->dropConstrainedForeignId('checked_in_by');
            }
            if (Schema::hasColumn('event_registrations', 'ticket_code')) {
                $table->dropUnique(['ticket_code']);
            }
            $table->dropColumn(array_values(array_filter(
                ['ticket_code', 'confirmation_sent_at', 'attendance_notice_sent_at', 'thank_you_sent_at'],
                fn ($c) => Schema::hasColumn('event_registrations', $c),
            )));
        });
    }
};
