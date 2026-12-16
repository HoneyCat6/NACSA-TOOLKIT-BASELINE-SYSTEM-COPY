<?php

namespace App\Models;

use App\Enums\Band;
use App\Enums\ElementStatus;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Guarded(['id'])]
class Assessment extends Model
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
            'overall_score' => 'decimal:3',
            'overall_band' => Band::class,
            'govern_score' => 'decimal:2',
            'identify_score' => 'decimal:2',
            'protect_score' => 'decimal:2',
            'detect_score' => 'decimal:2',
            'respond_score' => 'decimal:2',
            'recover_score' => 'decimal:2',
            'parse_warnings' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<NcsbTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(NcsbTemplate::class, 'ncsb_template_id');
    }

    /**
     * Core elements in the template this cycle was assessed with, N/A ones included.
     */
    public function coreElementCount(): int
    {
        return $this->template?->element_count ?? config('ncsb.element_count');
    }

    /**
     * Answered in the system rather than uploaded as a workbook (DECISIONS D-73).
     */
    public function wasCompletedInSystem(): bool
    {
        return $this->stored_path === null;
    }

    public function sourceLabel(): string
    {
        return $this->original_filename ?? 'Completed in the system';
    }

    /**
     * False when the two cycles used templates that score differently, so a change in level may not be real (DECISIONS D-75).
     */
    public function usesComparableTemplate(self $other): bool
    {
        return $this->template === null || $other->template === null || $this->template->isComparableTo($other->template);
    }

    /** @return BelongsTo<Sector, $this> */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /** @return HasMany<SectorConstructScore, $this> */
    public function sectorConstructScores(): HasMany
    {
        return $this->hasMany(SectorConstructScore::class);
    }

    public function sectorMaturityAverage(): ?float
    {
        $average = $this->loadMissing('sectorConstructScores')->sectorConstructScores
            ->map(fn (SectorConstructScore $score): ?int => $score->maturity_level?->value)
            ->avg();

        return $average === null ? null : round($average, 2);
    }

    public function overallScoreLabel(): string
    {
        return $this->overall_score ?? Band::NotApplicable->value;
    }

    /** @return list<string> */
    public function disabledCoreCodes(): array
    {
        return $this->elements()
            ->where('status', ElementStatus::Disabled)
            ->orderBy('element_code')
            ->pluck('element_code')
            ->all();
    }

    /**
     * @return HasMany<AssessmentElement, $this>
     */
    public function elements(): HasMany
    {
        return $this->hasMany(AssessmentElement::class);
    }

    /**
     * @return HasOne<AssessmentTrend, $this>
     */
    public function trend(): HasOne
    {
        return $this->hasOne(AssessmentTrend::class);
    }

    /**
     * @return HasMany<ExecutiveReport, $this>
     */
    public function reports(): HasMany
    {
        return $this->hasMany(ExecutiveReport::class);
    }

    /**
     * Compliance deadlines this upload met (DECISIONS D-40).
     *
     * @return HasMany<ComplianceDeadline, $this>
     */
    public function metDeadlines(): HasMany
    {
        return $this->hasMany(ComplianceDeadline::class, 'met_by_assessment_id');
    }

    /**
     * The cycle immediately before this one.
     */
    public function previous(): ?self
    {
        return static::query()
            ->where('sector_id', $this->sector_id)
            ->where('assessment_date', '<', $this->assessment_date)
            ->newestFirst()
            ->first();
    }

    /**
     * Only the most recent cycle can be deleted, so no other cycle's trend ever needs recomputing (DECISIONS D-35).
     */
    public function isLatest(): bool
    {
        return static::query()->where('sector_id', $this->sector_id)->newestFirst()->value('id') === $this->id;
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function chronological(Builder $query): void
    {
        $query->orderBy('assessment_date')->orderBy('id');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function newestFirst(Builder $query): void
    {
        $query->orderByDesc('assessment_date')->orderByDesc('id');
    }
}
