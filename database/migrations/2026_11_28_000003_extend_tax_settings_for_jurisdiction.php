<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tax_settings', function (Blueprint $table): void {
            $table->char('country_code', 2)->default('SA')->after('tax_type');
            $table->string('region_code', 20)->nullable()->after('country_code');
            $table->date('effective_from')->nullable()->after('is_default');
            $table->date('effective_to')->nullable()->after('effective_from');
            $table->index(['company_id', 'country_code', 'region_code', 'effective_from'], 'tax_settings_effective_lookup');
        });
    }

    public function down(): void
    {
        Schema::table('tax_settings', function (Blueprint $table): void {
            $table->dropIndex('tax_settings_effective_lookup');
            $table->dropColumn(['country_code', 'region_code', 'effective_from', 'effective_to']);
        });
    }
};
