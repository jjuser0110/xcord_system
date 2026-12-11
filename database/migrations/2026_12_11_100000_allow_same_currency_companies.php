<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Two companies may now share one currency (e.g. two MYR companies),
     * and each company keeps its own bank list.
     */
    public function up(): void
    {
        // Currency no longer has to be unique per country/company
        Schema::table('countries', function (Blueprint $table) {
            $table->dropUnique(['currency_code']);
            $table->index('currency_code');
        });

        // Bank names are unique per company (checked in BankController), not system-wide
        Schema::table('banks', function (Blueprint $table) {
            $table->dropUnique(['bank_name', 'deleted_at']);
            $table->dropUnique(['short_name', 'deleted_at']);
            $table->index(['country_id', 'short_name']);
        });

        // History of bank accounts moved between companies
        Schema::create('bank_setting_moves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_setting_id')->constrained('bank_settings')->cascadeOnDelete();
            $table->foreignId('from_country_id')->constrained('countries')->restrictOnDelete();
            $table->foreignId('to_country_id')->constrained('countries')->restrictOnDelete();
            $table->foreignId('from_bank_id')->nullable()->constrained('banks')->nullOnDelete();
            $table->foreignId('to_bank_id')->nullable()->constrained('banks')->nullOnDelete();
            $table->decimal('balance', 15, 2)->default(0);
            $table->unsignedInteger('transaction_count')->default(0);
            $table->text('remark')->nullable();
            $table->foreignId('moved_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bank_setting_moves');

        Schema::table('banks', function (Blueprint $table) {
            $table->dropIndex(['country_id', 'short_name']);
            $table->unique(['bank_name', 'deleted_at']);
            $table->unique(['short_name', 'deleted_at']);
        });

        Schema::table('countries', function (Blueprint $table) {
            $table->dropIndex(['currency_code']);
            $table->unique('currency_code');
        });
    }
};
