<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('tax_rules') && Schema::hasColumn('tax_rules', 'unit')) {
            Schema::table('tax_rules', function (Blueprint $table): void {
                $table->string('unit', 64)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('tax_rules') && Schema::hasColumn('tax_rules', 'unit')) {
            Schema::table('tax_rules', function (Blueprint $table): void {
                $table->string('unit', 30)->nullable()->change();
            });
        }
    }
};
