<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Courses can be free or paid. On a paid course the certificate is held until the
 * tuition is paid; payments go through the usual checkout, linked to the course.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courses', function (Blueprint $table): void {
            if (! Schema::hasColumn('courses', 'requires_payment')) {
                $table->boolean('requires_payment')->default(false)->after('pass_mark');
            }
            if (! Schema::hasColumn('courses', 'tuition_amount')) {
                $table->decimal('tuition_amount', 12, 2)->nullable()->after('requires_payment');
            }
            if (! Schema::hasColumn('courses', 'tuition_currency')) {
                $table->string('tuition_currency', 3)->default('UGX')->after('tuition_amount');
            }
        });

        if (! Schema::hasColumn('donations', 'course_id')) {
            Schema::table('donations', function (Blueprint $table): void {
                $table->foreignId('course_id')->nullable()->after('campaign_id')
                    ->constrained('courses')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('donations', 'course_id')) {
            Schema::table('donations', function (Blueprint $table): void {
                $table->dropConstrainedForeignId('course_id');
            });
        }

        Schema::table('courses', function (Blueprint $table): void {
            foreach (['tuition_currency', 'tuition_amount', 'requires_payment'] as $column) {
                if (Schema::hasColumn('courses', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
