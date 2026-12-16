<?php

namespace App\Http\Controllers;

use App\Enums\MaturityLevel;
use App\Http\Requests\StoreAssessmentDraftRequest;
use App\Http\Requests\SubmitAssessmentDraftRequest;
use App\Http\Requests\UpdateAssessmentDraftRequest;
use App\Models\AssessmentDraft;
use App\Models\NcsbElement;
use App\Models\NcsbTemplate;
use App\Models\Sector;
use App\Models\SectorConstruct;
use App\Services\AssessmentDraftService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Answer the NCSB questionnaire in the system instead of in Excel (DECISIONS D-72 – D-74).
 */
class AssessmentDraftController extends Controller
{
    public function create(): View
    {
        Gate::authorize('create', AssessmentDraft::class);

        return view('assessments.drafts.create', [
            'templates' => NcsbTemplate::query()->orderByDesc('is_current')->orderByDesc('id')->get(),
            'sectors' => Sector::query()->orderBy('name')->get(),
        ]);
    }

    public function store(StoreAssessmentDraftRequest $request, AssessmentDraftService $drafts): RedirectResponse
    {
        return redirect()->route('assessments.drafts.show', $drafts->start($request->validated(), $request->user()));
    }

    public function show(AssessmentDraft $draft): View
    {
        Gate::authorize('update', $draft);

        $draft->load(['template.elements', 'sector', 'creator', 'editor']);
        $elements = $draft->applicableElements();
        $constructs = $draft->sector?->constructs()->orderBy('code')->get() ?? collect();

        // One section per category, in the order the toolkit asks them.
        $sections = $elements
            ->chunkWhile(fn (NcsbElement $element, int $key, Collection $chunk): bool => $chunk->last()->category === $element->category)
            ->values();

        return view('assessments.drafts.show', [
            'draft' => $draft,
            'sections' => $sections,
            'notApplicable' => $draft->template->elements->whereNotIn('code', $elements->pluck('code')),
            'constructs' => $constructs,
            'state' => [
                'save_url' => route('assessments.drafts.update', $draft),
                'saved_at' => $draft->updated_at->format('H:i'),
                'open_review' => session()->has('errors'),
                'sections' => $sections->map(fn (Collection $section): array => $section->pluck('code')->all())->all(),
                'maturity_levels' => array_map(fn (MaturityLevel $level): array => [
                    'label' => "Level {$level->value} · {$level->label()}",
                    'colour' => $level->severity()->colour(),
                    'text_colour' => $level->severity()->textColour(),
                ], MaturityLevel::cases()),
                'elements' => $elements->map(fn (NcsbElement $element): array => [
                    'code' => $element->code,
                    'name' => $element->name,
                    'thresholds' => [$element->threshold_l1, $element->threshold_l2, $element->threshold_l3],
                ])->all(),
                'answers' => (object) $elements->mapWithKeys(fn (NcsbElement $element): array => [
                    $element->code => $draft->answers[$element->code] ?? array_fill(0, $element->question_count, null),
                ])->all(),
                'levels' => (object) $constructs->mapWithKeys(fn (SectorConstruct $construct): array => [
                    $construct->id => (string) ($draft->sector_levels[$construct->id] ?? ''),
                ])->all(),
            ],
        ]);
    }

    /**
     * Autosave endpoint for the questionnaire page.
     */
    public function update(UpdateAssessmentDraftRequest $request, AssessmentDraft $draft, AssessmentDraftService $drafts): JsonResponse
    {
        $draft = $drafts->save($draft, $request->answers(), $request->sectorLevels(), $request->user());

        return response()->json(['saved_at' => $draft->updated_at->format('H:i')]);
    }

    public function submit(SubmitAssessmentDraftRequest $request, AssessmentDraft $draft, AssessmentDraftService $drafts): RedirectResponse
    {
        $assessment = $drafts->submit(
            $draft,
            $request->string('cycle_label')->trim()->toString(),
            $request->date('assessment_date'),
            $request->user(),
        );

        return redirect()
            ->route('assessments.show', $assessment)
            ->with('status', "{$assessment->cycle_label} was submitted and scored.");
    }

    public function destroy(Request $request, AssessmentDraft $draft, AssessmentDraftService $drafts): RedirectResponse
    {
        Gate::authorize('update', $draft);

        $drafts->discard($draft, $request->user());

        return redirect()
            ->route('assessments.index')
            ->with('status', "The draft {$draft->cycle_label} was discarded.");
    }
}
