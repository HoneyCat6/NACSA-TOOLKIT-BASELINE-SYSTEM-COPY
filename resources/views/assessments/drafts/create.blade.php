@extends('layouts.app')

@section('title', 'Start assessment')

@section('content')
    <h1 class="h3 mb-1">Start assessment</h1>
    <p class="text-muted">Answer the NCSB questionnaire here instead of in Excel. Answers save as you go, so you can stop and continue later.</p>

    @if ($templates->isEmpty())
        <div class="card shadow-sm">
            <div class="card-body text-center py-5">
                <p class="lead mb-1">No NCSB template yet</p>
                <p class="text-muted mb-3">Upload the blank NCSB toolkit first. Its questions become the questionnaire.</p>
                <a href="{{ route('templates.index') }}" class="btn btn-primary">Upload template</a>
            </div>
        </div>
    @else
        <div class="row">
            <div class="col-lg-7 col-xl-6">
                <div class="card shadow-sm">
                    <form method="POST" action="{{ route('assessments.drafts.store') }}" class="card-body">
                        @csrf

                        <div class="row g-3 mb-3">
                            <div class="col-sm-7">
                                <label for="cycle_label" class="form-label">Cycle label</label>
                                <input id="cycle_label" type="text" name="cycle_label" value="{{ old('cycle_label') }}" maxlength="50" required
                                       placeholder="e.g. Cycle 2026 H1" class="form-control @error('cycle_label') is-invalid @enderror">
                                @error('cycle_label')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                            <div class="col-sm-5">
                                <label for="assessment_date" class="form-label">Assessment date</label>
                                <input id="assessment_date" type="date" name="assessment_date" value="{{ old('assessment_date', today()->toDateString()) }}"
                                       max="{{ today()->toDateString() }}" required
                                       class="form-control @error('assessment_date') is-invalid @enderror">
                                @error('assessment_date')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="ncsb_template_id" class="form-label">Template</label>
                            <select id="ncsb_template_id" name="ncsb_template_id" class="form-select @error('ncsb_template_id') is-invalid @enderror">
                                @foreach ($templates as $template)
                                    <option value="{{ $template->id }}" @selected((string) $template->id === old('ncsb_template_id'))>
                                        NCSB {{ $template->version }}{{ $template->is_current ? ' (current)' : '' }} — {{ $template->element_count }} elements, {{ $template->question_count }} questions
                                    </option>
                                @endforeach
                            </select>
                            @error('ncsb_template_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text">Newer version released? <a href="{{ route('templates.index') }}">Upload its blank toolkit</a> first.</div>
                        </div>

                        @if ($sectors->isNotEmpty())
                            <div class="mb-3">
                                <label for="sector_id" class="form-label">Sector</label>
                                <select id="sector_id" name="sector_id" class="form-select @error('sector_id') is-invalid @enderror">
                                    <option value="">Standard NCSB baseline</option>
                                    @foreach ($sectors as $sector)
                                        <option value="{{ $sector->id }}" @selected((string) $sector->id === old('sector_id'))>{{ $sector->name }}</option>
                                    @endforeach
                                </select>
                                @error('sector_id')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        @endif

                        <button type="submit" class="btn btn-primary">Start answering</button>
                        <a href="{{ route('assessments.index') }}" class="btn btn-link">Cancel</a>
                    </form>
                </div>
                <p class="small text-muted mt-3">Already have a completed workbook? <a href="{{ route('assessments.upload') }}">Upload it instead</a>.</p>
            </div>
        </div>
    @endif
@endsection
