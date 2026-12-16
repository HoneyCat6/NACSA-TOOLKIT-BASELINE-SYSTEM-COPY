<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One version of the NCSB self-assessment toolkit and its elements (DECISIONS D-70).
 */
#[Guarded(['id'])]
class NcsbTemplate extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'layout' => 'array',
            'is_current' => 'boolean',
        ];
    }

    /**
     * The template new assessments start from.
     */
    public static function current(): ?self
    {
        return static::query()->where('is_current', true)->first();
    }

    /**
     * Elements in questionnaire order.
     *
     * @return HasMany<NcsbElement, $this>
     */
    public function elements(): HasMany
    {
        return $this->hasMany(NcsbElement::class)->orderBy('sort_order');
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * Levels can be compared across versions only when both score the same elements the same way (DECISIONS D-75).
     */
    public function isComparableTo(self $other): bool
    {
        return $this->is($other) || $this->scoringRules() === $other->scoringRules();
    }

    /**
     * @return array<string, array{string, int, int, int, int}>
     */
    private function scoringRules(): array
    {
        return $this->elements
            ->sortBy('code')
            ->mapWithKeys(fn (NcsbElement $element): array => [$element->code => [
                $element->domain->value,
                $element->question_count,
                $element->threshold_l1,
                $element->threshold_l2,
                $element->threshold_l3,
            ]])
            ->all();
    }
}
