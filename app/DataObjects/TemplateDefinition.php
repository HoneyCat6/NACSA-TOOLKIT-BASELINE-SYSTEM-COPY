<?php

namespace App\DataObjects;

/**
 * Everything the system needs from a blank NCSB toolkit, before element codes are assigned (DECISIONS D-71).
 */
final readonly class TemplateDefinition
{
    /**
     * @param  array{sheets: list<string>, element_column: string, question_column: string, response_column: string}  $layout
     * @param  list<array{domain: string, category: string, name: string, description: string, first_row: int, last_row: int, question_count: int, questions: list<string>, threshold_l1: int, threshold_l2: int, threshold_l3: int, requirement_l1: string, requirement_l2: string, requirement_l3: string, sort_order: int}>  $elements  in questionnaire order
     */
    public function __construct(
        public array $layout,
        public array $elements,
    ) {}

    public function questionCount(): int
    {
        return array_sum(array_column($this->elements, 'question_count'));
    }
}
