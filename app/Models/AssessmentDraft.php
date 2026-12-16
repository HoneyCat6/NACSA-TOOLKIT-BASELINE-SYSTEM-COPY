<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An assessment being answered in the system. It becomes an Assessment only when submitted, so
 * dashboards, trends and reports never see unfinished answers (DECISIONS D-72).
 */
#[Guarded(['id'])]
class AssessmentDraft extends Model
{
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'assessment_date' => 'date',
            'answers' => 'encrypted:array',
            'sector_levels' => 'array',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return BelongsTo<NcsbTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(NcsbTemplate::class, 'ncsb_template_id');
    }

    /** @return BelongsTo<Sector, $this> */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /**
     * The template's elements without those the sector marks N/A.
     *
     * @return Collection<int, NcsbElement>
     */
    public function applicableElements(): Collection
    {
        $disabledCodes = $this->sector?->disabledCoreCodes() ?? [];

        return $this->template->elements
            ->reject(fn (NcsbElement $element): bool => in_array($element->code, $disabledCodes, true))
            ->values();
    }

    /**
     * An element is complete at its first "No", or once every question is "Yes".
     */
    public function isAnswered(NcsbElement $element): bool
    {
        $answers = $this->answers[$element->code] ?? [];

        return in_array(false, $answers, true)
            || count(array_filter($answers, fn (?bool $answer): bool => $answer === true)) === $element->question_count;
    }
}
