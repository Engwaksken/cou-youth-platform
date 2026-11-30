<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('survey_questions') || Schema::hasColumn('survey_questions', 'help_text')) {
            return;
        }

        // Optional line under a question, like a Google Forms question description.
        Schema::table('survey_questions', function (Blueprint $table): void {
            $table->string('help_text', 500)->nullable()->after('prompt');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('survey_questions', 'help_text')) {
            Schema::table('survey_questions', function (Blueprint $table): void {
                $table->dropColumn('help_text');
            });
        }
    }
};
