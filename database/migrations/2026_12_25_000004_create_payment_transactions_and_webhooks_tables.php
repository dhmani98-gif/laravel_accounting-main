<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('subscription_invoice_id')->constrained('subscription_invoices')->cascadeOnDelete();
            $table->string('provider', 40)->default('moyasar'); // moyasar | bank_transfer | manual
            $table->string('external_payment_id', 160)->unique();
            $table->unsignedBigInteger('amount_halalas');
            $table->decimal('amount', 10, 2);
            $table->string('currency', 10)->default('SAR');
            $table->string('status', 30)->default('initiated'); // initiated | paid | failed | refunded
            $table->string('payment_method_type', 40)->nullable(); // mada | applepay | creditcard | stcpay | bank_transfer
            $table->string('card_brand', 30)->nullable();
            $table->string('card_last4', 8)->nullable();
            $table->string('failure_reason', 255)->nullable();
            $table->json('gateway_payload')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['company_id', 'status']);
            $table->index(['subscription_invoice_id', 'status']);
        });

        Schema::create('webhook_events', function (Blueprint $table): void {
            $table->id();
            $table->string('provider', 40);
            $table->string('event_id', 160);
            $table->string('event_type', 80)->nullable();
            $table->string('status', 30)->default('received'); // received | processed | ignored | failed
            $table->json('payload')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->unique(['provider', 'event_id']);
            $table->index(['provider', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
        Schema::dropIfExists('payment_transactions');
    }
};
