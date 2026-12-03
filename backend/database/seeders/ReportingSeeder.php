<?php

namespace Database\Seeders;

use App\Core\Models\AdministrativeUnit;
use App\Modules\Reporting\Models\ReportConfiguration;
use Illuminate\Database\Seeder;

class ReportingSeeder extends Seeder
{
    public function run(): void
    {
        $nationalUnit = AdministrativeUnit::where('tier_level', 'NATIONAL')->first();

        $templates = [
            [
                'config_code' => 'RPT-TPL-EXEC-001',
                'title_en' => 'National Disaster & Response Executive Summary',
                'title_bn' => 'জাতীয় দুর্যোগ ও সাড়াদান নির্বাহী সারসংক্ষেপ',
                'description_en' => 'Cross-module KPI rollup covering active disasters, verified beneficiaries, relief disbursements, verified damage loss, and response operations.',
                'description_bn' => 'সক্রিয় দুর্যোগ, যাচাইকৃত উপকারভোগী, ত্রাণ বিতরণ, যাচাইকৃত ক্ষয়ক্ষতি এবং সাড়াদান অভিযানের সমন্বিত সারসংক্ষেপ।',
                'report_type' => ReportConfiguration::REPORT_TYPE_EXECUTIVE_SUMMARY,
                'time_granularity' => ReportConfiguration::GRANULARITY_MONTHLY,
                'selected_columns' => ['module', 'total_records', 'verified_records', 'unverified_or_pending', 'completeness_pct', 'primary_metric'],
                'filters' => [],
                'group_by' => 'module',
                'sort_by' => 'total_records',
                'sort_dir' => 'desc',
                'chart_type' => ReportConfiguration::CHART_BAR,
                'visibility' => ReportConfiguration::VISIBILITY_NATIONAL,
            ],
            [
                'config_code' => 'RPT-TPL-GEO-002',
                'title_en' => 'District-wise Disaster Impact & Relief Coverage',
                'title_bn' => 'জেলা-ভিত্তিক দুর্যোগ প্রভাব ও ত্রাণ কভারেজ',
                'description_en' => 'Geographical rollup of affected households, vulnerable beneficiaries, relief coverage, and verified damage loss by district.',
                'description_bn' => 'জেলা অনুযায়ী ক্ষতিগ্রস্ত পরিবার, ঝুঁকিপূর্ণ উপকারভোগী, ত্রাণ কভারেজ এবং যাচাইকৃত আর্থিক ক্ষতির বিশ্লেষণ।',
                'report_type' => ReportConfiguration::REPORT_TYPE_GEOGRAPHICAL_COVERAGE,
                'time_granularity' => ReportConfiguration::GRANULARITY_MONTHLY,
                'selected_columns' => ['unit_name_en', 'unit_name_bn', 'tier_level', 'disasters_count', 'households_total', 'households_approved', 'relief_vouchers_count', 'verified_damage_loss_bdt'],
                'filters' => ['tier_level' => 'DISTRICT'],
                'group_by' => 'administrative_unit_id',
                'sort_by' => 'verified_damage_loss_bdt',
                'sort_dir' => 'desc',
                'chart_type' => ReportConfiguration::CHART_HEATMAP,
                'visibility' => ReportConfiguration::VISIBILITY_NATIONAL,
            ],
            [
                'config_code' => 'RPT-TPL-DMG-003',
                'title_en' => 'Verified D-Form Sectoral Damage & Financial Loss',
                'title_bn' => 'যাচাইকৃত ডি-ফর্ম খাতভিত্তিক ক্ষয়ক্ষতি ও আর্থিক লোকসান',
                'description_en' => 'Separates verified/approved D-Form assessments from pending drafts to prevent unverified estimates from inflating loss totals.',
                'description_bn' => 'যাচাইকৃত ও অনুমোদিত ডি-ফর্ম ক্ষয়ক্ষতির সাথে খসড়া/অপেক্ষমাণ নিরূপণের পৃথক তুলনামূলক প্রতিবেদন।',
                'report_type' => ReportConfiguration::REPORT_TYPE_DAMAGE_ASSESSMENT,
                'time_granularity' => ReportConfiguration::GRANULARITY_MONTHLY,
                'selected_columns' => ['d_form_code', 'disaster_name', 'unit_name', 'verification_status', 'affected_households', 'total_fully_damaged', 'total_estimated_loss_bdt', 'assessment_date'],
                'filters' => [],
                'group_by' => 'verification_status',
                'sort_by' => 'total_estimated_loss_bdt',
                'sort_dir' => 'desc',
                'chart_type' => ReportConfiguration::CHART_BAR,
                'visibility' => ReportConfiguration::VISIBILITY_NATIONAL,
            ],
            [
                'config_code' => 'RPT-TPL-REL-004',
                'title_en' => 'Relief Requisition, Allocation & Distribution Progress',
                'title_bn' => 'ত্রাণ চাহিদাপত্র, বরাদ্দ ও বিতরণ অগ্রগতি প্রতিবেদন',
                'description_en' => 'Tracks requested vs allocated vs physically distributed relief quantities and verified vouchers across jurisdictions.',
                'description_bn' => 'চাহিদাকৃত, বরাদ্দকৃত ও প্রকৃত বিতরণকৃত ত্রাণ পরিমাণ এবং যাচাইকৃত ভাউচারের অগ্রগতি।',
                'report_type' => ReportConfiguration::REPORT_TYPE_RELIEF_DISTRIBUTION,
                'time_granularity' => ReportConfiguration::GRANULARITY_MONTHLY,
                'selected_columns' => ['allocation_order_no', 'disaster_name', 'unit_name', 'status', 'quantity_allocated', 'quantity_distributed', 'distribution_pct'],
                'filters' => [],
                'group_by' => 'status',
                'sort_by' => 'quantity_allocated',
                'sort_dir' => 'desc',
                'chart_type' => ReportConfiguration::CHART_BAR,
                'visibility' => ReportConfiguration::VISIBILITY_NATIONAL,
            ],
            [
                'config_code' => 'RPT-TPL-PRJ-005',
                'title_en' => 'Rehabilitation & DRR Project Physical vs Financial Progress',
                'title_bn' => 'পুনর্বাসন ও দুর্যোগ ঝুঁকি হ্রাস প্রকল্পের ভৌত ও আর্থিক অগ্রগতি',
                'description_en' => 'Monitors approved budgets, released funds, expenditures, physical completion, and delayed schemes.',
                'description_bn' => 'অনুমোদিত বাজেট, ছাড়কৃত অর্থ, ব্যয়, ভৌত অগ্রগতি এবং বিলম্বিত প্রকল্পের পর্যবেক্ষণ।',
                'report_type' => ReportConfiguration::REPORT_TYPE_PROJECT_PROGRESS,
                'time_granularity' => ReportConfiguration::GRANULARITY_QUARTERLY,
                'selected_columns' => ['project_code', 'title_en', 'unit_name', 'status', 'approved_budget_bdt', 'expenditure_bdt', 'physical_progress_pct', 'is_delayed'],
                'filters' => [],
                'group_by' => 'status',
                'sort_by' => 'approved_budget_bdt',
                'sort_dir' => 'desc',
                'chart_type' => ReportConfiguration::CHART_BAR,
                'visibility' => ReportConfiguration::VISIBILITY_NATIONAL,
            ],
        ];

        foreach ($templates as $tpl) {
            ReportConfiguration::updateOrCreate(
                ['config_code' => $tpl['config_code']],
                array_merge($tpl, [
                    'administrative_unit_id' => $nationalUnit?->id,
                    'is_system' => true,
                    'is_active' => true,
                ])
            );
        }
    }
}
