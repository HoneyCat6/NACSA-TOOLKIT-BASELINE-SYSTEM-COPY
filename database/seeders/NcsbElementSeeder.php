<?php

namespace Database\Seeders;

use App\Enums\Domain;
use App\Models\NcsbElement;
use App\Models\NcsbTemplate;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeds the 33 NCSB v1.4 elements from the mapping extracted from the official toolkit (PRD Appendix A).
 */
class NcsbElementSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $data = json_decode(file_get_contents(config('ncsb.reference_data')), true, flags: JSON_THROW_ON_ERROR);
        $elements = $data['elements'];

        if (count($elements) !== config('ncsb.element_count')
            || array_sum(array_column($elements, 'question_count')) !== config('ncsb.question_count')) {
            throw new RuntimeException('NCSB reference data must contain 33 elements and 125 questions.');
        }

        $template = NcsbTemplate::query()->updateOrCreate(['version' => $data['template_version']], [
            'original_filename' => basename($data['source']),
            'layout' => [
                'sheets' => config('ncsb.sheets'),
                'element_column' => config('ncsb.questionnaire.element_column'),
                'question_column' => config('ncsb.questionnaire.question_column'),
                'response_column' => config('ncsb.questionnaire.response_column'),
            ],
            'element_count' => config('ncsb.element_count'),
            'question_count' => config('ncsb.question_count'),
        ]);

        // Re-seeding must not take over from a newer template that was uploaded.
        if (NcsbTemplate::current() === null) {
            $template->update(['is_current' => true]);
        }

        foreach ($elements as $element) {
            $domain = Domain::from($element['domain']);

            NcsbElement::query()->updateOrCreate(['ncsb_template_id' => $template->id, 'code' => $element['code']], [
                ...$element,
                'domain' => $domain,
                'domain_risk_weight' => $domain->riskWeight(),
            ]);
        }
    }
}
