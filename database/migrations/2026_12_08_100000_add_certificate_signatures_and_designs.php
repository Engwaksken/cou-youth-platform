<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'signature_path')) {
            Schema::table('users', function (Blueprint $table): void {
                // The person's own signature for certificates they are asked to sign (private disk).
                $table->string('signature_path')->nullable();
            });
        }

        if (! Schema::hasTable('certificate_designs')) {
            Schema::create('certificate_designs', function (Blueprint $table): void {
                $table->id();
                $table->string('type', 20);
                $table->string('name', 120);
                // A finished design (A4 landscape artwork) on the private disk; the details are printed over it.
                $table->string('image_path');
                $table->boolean('is_active')->default(false);
                $table->json('settings')->nullable();
                $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['type', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('certificate_designs');

        if (Schema::hasColumn('users', 'signature_path')) {
            Schema::table('users', function (Blueprint $table): void {
                $table->dropColumn('signature_path');
            });
        }
    }
};
