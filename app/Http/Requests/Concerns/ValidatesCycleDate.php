<?php

namespace App\Http\Requests\Concerns;

use App\Models\Assessment;
use Illuminate\Contracts\Validation\Validator;

/**
 * DECISIONS D-32: each cycle must be dated later than the latest one in the same series (sector or standard baseline).
 */
trait ValidatesCycleDate
{
    protected function assertLaterThanLatestCycle(Validator $validator, ?int $sectorId): void
    {
        $latest = Assessment::query()->where('sector_id', $sectorId)->newestFirst()->first();

        if ($latest !== null && $this->date('assessment_date')->lte($latest->assessment_date)) {
            $validator->errors()->add('assessment_date', "The assessment date must be later than the latest cycle, {$latest->cycle_label} ({$latest->assessment_date->format('j M Y')}).");
        }
    }
}
