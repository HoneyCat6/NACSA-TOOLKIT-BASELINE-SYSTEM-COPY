@extends('layouts.app')

@section('title', 'NCSB '.$template->version)

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h1 class="h3 mb-1">
                NCSB {{ $template->version }}
                @if ($template->is_current)
                    <span class="badge text-bg-success align-middle fs-6">Current</span>
                @endif
            </h1>
            <p class="text-muted small mb-0">{{ $template->element_count }} elements · {{ $template->question_count }} questions · <span class="text-break">{{ $template->original_filename }}</span></p>
        </div>
        <div class="d-flex gap-2">
            @can('create', App\Models\AssessmentDraft::class)
                <a href="{{ route('assessments.drafts.create') }}" class="btn btn-primary btn-sm">Start assessment</a>
            @endcan
            <a href="{{ route('templates.index') }}" class="btn btn-outline-secondary btn-sm">All templates</a>
        </div>
    </div>

    <p class="small text-muted">The last column is how many "Yes" answers Levels 1, 2 and 3 need, read from the toolkit's scoring formulas. The overall score and its bands are set by this system, not read from the toolkit.</p>

    <div class="card shadow-sm">
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th scope="col">Code</th>
                        <th scope="col">Element and questions</th>
                        <th scope="col">Domain</th>
                        <th scope="col" class="text-nowrap">Level 1 / 2 / 3</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($template->elements as $element)
                        <tr>
                            <td class="fw-semibold text-nowrap">{{ $element->code }}</td>
                            <td>
                                <details>
                                    <summary>{{ $element->name }} <span class="small text-muted">({{ $element->question_count }} {{ Str::plural('question', $element->question_count) }})</span></summary>
                                    <ul class="small list-unstyled mt-2 mb-0">
                                        @foreach ($element->questions as $question)
                                            <li>{{ $question }}</li>
                                        @endforeach
                                    </ul>
                                </details>
                                <div class="small text-muted">{{ $element->category }}</div>
                            </td>
                            <td class="small">{{ $element->domain->label() }}</td>
                            <td class="text-nowrap">{{ $element->threshold_l1 }} / {{ $element->threshold_l2 }} / {{ $element->threshold_l3 }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
