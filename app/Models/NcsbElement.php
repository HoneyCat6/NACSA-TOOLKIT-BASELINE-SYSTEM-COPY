<?php

namespace App\Models;

use App\Enums\Domain;
use App\Enums\MaturityLevel;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * NCSB reference data — read from an official toolkit, never edited by hand (PRD §6, DECISIONS D-70).
 * Each template version has its own rows; the same control keeps its code across versions.
 */
#[Guarded([])]
class NcsbElement extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'domain' => Domain::class,
            'questions' => 'array',
        ];
    }

    /** @return BelongsTo<NcsbTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(NcsbTemplate::class, 'ncsb_template_id');
    }

    /**
     * Elements of the template new assessments use.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function current(Builder $query): void
    {
        $query->whereRelation('template', 'is_current', true);
    }

    /** @return HasMany<SectorCoreConstruct, $this> */
    public function sectorOverrides(): HasMany
    {
        return $this->hasMany(SectorCoreConstruct::class);
    }

    /**
     * Requirement text for reaching the given level (used verbatim in remediation actions).
     */
    public function requirementFor(MaturityLevel $level): ?string
    {
        return match ($level) {
            MaturityLevel::Initial => null,
            MaturityLevel::Basic => $this->requirement_l1,
            MaturityLevel::Intermediate => $this->requirement_l2,
            MaturityLevel::Advanced => $this->requirement_l3,
        };
    }
}
