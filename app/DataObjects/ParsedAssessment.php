<?php

namespace App\DataObjects;

use App\Models\NcsbTemplate;

/**
 * Raw responses from a validated NCSB workbook (PRD §7.2) or an in-system assessment (DECISIONS D-72).
 */
final readonly class ParsedAssessment
{
    /**
     * @param  array<string, list<?bool>>  $responsesByElement  element code => answers in question order (true = Yes, false = No, null = blank)
     * @param  list<string>  $unansweredCodes  element codes whose questions are all blank (FR-13)
     * @param  int  $defaultedCellCount  blank cells before the first "No" in an element, treated as No (D-14)
     * @param  list<string>  $warnings  non-fatal parse warnings (D-12, D-13)
     * @param  ?NcsbTemplate  $template  the version that was answered; null means the current one
     */
    public function __construct(
        public array $responsesByElement,
        public array $unansweredCodes,
        public int $defaultedCellCount,
        public array $warnings,
        public ?NcsbTemplate $template = null,
    ) {}
}
