<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('zatca_devices')) {
            Schema::create('zatca_devices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->string('egs_serial_number', 160);
                $table->string('organization_identifier', 30);
                $table->string('organization_unit_name', 160)->nullable();
                $table->string('common_name', 160);
                $table->string('environment', 30)->default('sandbox');
                $table->string('invoice_type_code', 10)->default('1100');
                $table->string('location_address', 255)->nullable();
                $table->string('industry_business_category', 160)->nullable();
                $table->string('status', 40)->default('pending');
                $table->text('csr_pem')->nullable();
                $table->text('private_key_encrypted')->nullable();
                $table->string('compliance_request_id', 120)->nullable();
                $table->text('compliance_csid_encrypted')->nullable();
                $table->text('compliance_secret_encrypted')->nullable();
                $table->string('production_request_id', 120)->nullable();
                $table->text('production_csid_encrypted')->nullable();
                $table->text('production_secret_encrypted')->nullable();
                $table->unsignedBigInteger('last_icv')->default(0);
                $table->string('last_pih', 128)->default('NWZlY2ViNjZmZmM4NmYzOGQ5NTI3ODZjNmQ2OTZjNzljMmRiYzIzOWRkNGU5MWI0NjcyOWQ3M2EyN2ZiNTdlOQ==');
                $table->timestamp('onboarded_at')->nullable();
                $table->timestamps();

                $table->unique(['company_id', 'environment'], 'zatca_devices_company_env_unique');
                $table->index(['company_id', 'status'], 'zatca_devices_company_status_idx');
            });
        }

        if (! Schema::hasTable('zatca_invoices')) {
            Schema::create('zatca_invoices', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
                $table->foreignId('invoice_id')->constrained('invoices')->cascadeOnDelete();
                $table->foreignId('zatca_device_id')->nullable()->constrained('zatca_devices')->nullOnDelete();
                $table->string('uuid', 36)->unique();
                $table->unsignedBigInteger('icv');
                $table->string('pih', 128);
                $table->string('invoice_hash', 128);
                $table->string('invoice_type', 20)->default('simplified');
                $table->string('document_type_code', 10)->default('388');
                $table->string('invoice_subtype', 16)->default('0200000');
                $table->text('qr_tlv_base64');
                $table->longText('xml_content');
                $table->longText('signed_xml_content')->nullable();
                $table->string('status', 40)->default('generated');
                $table->string('clearance_status', 40)->nullable();
                $table->string('reporting_status', 40)->nullable();
                $table->json('zatca_warnings')->nullable();
                $table->json('zatca_errors')->nullable();
                $table->json('zatca_response')->nullable();
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();

                $table->unique('invoice_id', 'zatca_invoices_invoice_unique');
                $table->index(['company_id', 'status'], 'zatca_invoices_company_status_idx');
                $table->index(['company_id', 'icv'], 'zatca_invoices_company_icv_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('zatca_invoices');
        Schema::dropIfExists('zatca_devices');
    }
};
