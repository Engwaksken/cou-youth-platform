<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('phone_verified_at')->nullable()->after('phone');
            $table->index('phone');
        });

        // The phone or email a code was sent to, so a code only verifies that destination.
        Schema::table('verification_codes', function (Blueprint $table): void {
            $table->string('channel', 10)->default('email')->after('purpose');
            $table->string('destination', 190)->nullable()->after('channel');
        });

        Schema::table('guardian_consents', function (Blueprint $table): void {
            $table->string('verification_method', 30)->nullable()->after('status');
            $table->timestamp('consent_sms_sent_at')->nullable()->after('verification_method');
        });

        Schema::create('device_credentials', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('device_id', 190);
            $table->string('name', 120);
            $table->text('public_key');
            $table->string('algorithm', 10)->default('ES256');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'device_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_credentials');

        Schema::table('guardian_consents', function (Blueprint $table): void {
            $table->dropColumn(['verification_method', 'consent_sms_sent_at']);
        });

        Schema::table('verification_codes', function (Blueprint $table): void {
            $table->dropColumn(['channel', 'destination']);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['phone']);
            $table->dropColumn('phone_verified_at');
        });
    }
};
