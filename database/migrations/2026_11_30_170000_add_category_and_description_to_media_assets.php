<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media_assets', function (Blueprint $table): void {
            if (! Schema::hasColumn('media_assets', 'category')) {
                $table->string('category', 40)->nullable()->index();
            }
            if (! Schema::hasColumn('media_assets', 'description')) {
                $table->text('description')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('media_assets', function (Blueprint $table): void {
            foreach (['category', 'description'] as $column) {
                if (Schema::hasColumn('media_assets', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
