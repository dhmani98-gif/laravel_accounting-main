<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            [
                'code' => 'starter',
                'name' => 'Starter',
                'name_ar' => 'الأساسية',
                'description' => 'Essential accounting and Phase 1 e-invoicing for solo founders and micro-businesses.',
                'description_ar' => 'المحاسبة الأساسية والفوترة الإلكترونية (المرحلة الأولى) للمؤسسات الصغيرة والمتاجر الفردية.',
                'currency' => 'SAR',
                'monthly_price' => 149.00,
                'annual_price' => 1430.00,
                'trial_days' => 14,
                'limits' => [
                    'max_users' => 1,
                    'max_branches' => 1,
                    'max_monthly_invoices' => 100,
                ],
                'features' => [
                    'zatca_phase2' => false,
                    'saudi_vat_return' => false,
                    'sales_channels' => false,
                    'inventory_reports' => false,
                    'api_access' => false,
                    'priority_support' => false,
                ],
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => 1,
            ],
            [
                'code' => 'growth',
                'name' => 'Growth',
                'name_ar' => 'النمو',
                'description' => 'Full ZATCA Phase 2 (XAdES-BES) integration, Saudi VAT returns, multi-branch, and inventory reports.',
                'description_ar' => 'الربط الكامل مع فاتورة المرحلة الثانية (XAdES-BES)، إقرار ضريبة القيمة المضافة السعودي، الفروع المتعددة وتقارير المخزون.',
                'currency' => 'SAR',
                'monthly_price' => 349.00,
                'annual_price' => 3350.00,
                'trial_days' => 14,
                'limits' => [
                    'max_users' => 5,
                    'max_branches' => 3,
                    'max_monthly_invoices' => null,
                ],
                'features' => [
                    'zatca_phase2' => true,
                    'saudi_vat_return' => true,
                    'sales_channels' => true,
                    'inventory_reports' => true,
                    'api_access' => false,
                    'priority_support' => false,
                ],
                'is_active' => true,
                'is_featured' => true,
                'sort_order' => 2,
            ],
            [
                'code' => 'business',
                'name' => 'Business',
                'name_ar' => 'الأعمال',
                'description' => 'Unlimited users, branches, and invoices with full API access and priority support.',
                'description_ar' => 'مستخدمون وفروع وفواتير غير محدودة مع وصول كامل للـ API ودعم فني ذي أولوية.',
                'currency' => 'SAR',
                'monthly_price' => 699.00,
                'annual_price' => 6710.00,
                'trial_days' => 14,
                'limits' => [
                    'max_users' => null,
                    'max_branches' => null,
                    'max_monthly_invoices' => null,
                ],
                'features' => [
                    'zatca_phase2' => true,
                    'saudi_vat_return' => true,
                    'sales_channels' => true,
                    'inventory_reports' => true,
                    'api_access' => true,
                    'priority_support' => true,
                ],
                'is_active' => true,
                'is_featured' => false,
                'sort_order' => 3,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::updateOrCreate(
                ['code' => $plan['code']],
                $plan
            );
        }
    }
}
