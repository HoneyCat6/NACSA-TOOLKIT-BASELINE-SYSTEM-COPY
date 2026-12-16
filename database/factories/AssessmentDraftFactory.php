<?php

namespace Database\Factories;

use App\Models\AssessmentDraft;
use App\Models\NcsbElement;
use App\Models\NcsbTemplate;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Needs the NcsbElementSeeder for the template.
 *
 * @extends Factory<AssessmentDraft>
 */
class AssessmentDraftFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'created_by' => User::factory()->complianceOfficer(),
            'updated_by' => fn (array $attributes): int => $attributes['created_by'],
            'ncsb_template_id' => fn (): int => NcsbTemplate::current()->id,
            'cycle_label' => 'Draft '.fake()->unique()->numerify('#####'),
            'assessment_date' => '2026-06-01',
            'answers' => [],
            'sector_levels' => [],
        ];
    }

    /**
     * Every question answered "Yes", except the given elements.
     *
     * @param  array<string, list<?bool>>  $answers  element code => answers in question order
     */
    public function answered(array $answers = []): static
    {
        return $this->state(fn (array $attributes): array => ['answers' => [
            ...NcsbElement::query()->current()->get()
                ->mapWithKeys(fn (NcsbElement $element): array => [$element->code => array_fill(0, $element->question_count, true)])
                ->all(),
            ...$answers,
        ]]);
    }
}
