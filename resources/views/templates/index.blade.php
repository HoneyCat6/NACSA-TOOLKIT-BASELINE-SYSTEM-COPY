@extends('layouts.app')

@section('title', 'NCSB templates')

@section('content')
    <h1 class="h3 mb-1">NCSB templates</h1>
    <p class="text-muted">Each version of the official toolkit supplies the questions and scoring thresholds for assessments. Past cycles keep the version they were answered with.</p>

    <div class="row g-4">
        <div class="col-lg-7">
            @if ($templates->isEmpty())
                <p class="text-muted">No templates yet.</p>
            @else
                <div class="card shadow-sm">
                    <div class="table-responsive">
                        <table class="table align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th scope="col">Version</th>
                                    <th scope="col">Contents</th>
                                    <th scope="col">Added</th>
                                    <th scope="col"><span class="visually-hidden">Actions</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($templates as $template)
                                    <tr>
                                        <td>
                                            <a href="{{ route('templates.show', $template) }}" class="fw-semibold">NCSB {{ $template->version }}</a>
                                            @if ($template->is_current)
                                                <span class="badge text-bg-success ms-1">Current</span>
                                            @endif
                                            <div class="small text-muted text-break">{{ $template->original_filename }}</div>
                                        </td>
                                        <td class="small">{{ $template->element_count }} elements<br>{{ $template->question_count }} questions</td>
                                        <td class="small">
                                            {{ $template->created_at->format('j M Y') }}
                                            <div class="text-muted">{{ $template->uploader?->name ?? 'Included with the system' }}</div>
                                        </td>
                                        <td class="text-end">
                                            @if (! $template->is_current)
                                                <form method="POST" action="{{ route('templates.current', $template) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-sm btn-outline-primary">Make current</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>

        <div class="col-lg-5">
            <div class="card shadow-sm">
                <div class="card-body" x-data="{ version: {{ Js::from(is_string(old('version')) ? old('version') : '') }}, submitting: false }">
                    <h2 class="h5">Upload a new version</h2>
                    <p class="small text-muted">Use the blank official toolkit. The system reads its questions, requirements and scoring formulas, then uses it for new assessments.</p>
                    <form method="POST" action="{{ route('templates.store') }}" enctype="multipart/form-data" @submit="submitting = true">
                        @csrf
                        <div class="mb-3">
                            <label for="file" class="form-label">Blank toolkit (.xlsx, max {{ config('ncsb.max_upload_kb') / 1024 }} MB)</label>
                            <input id="file" type="file" name="file" accept=".xlsx" required class="form-control @error('file') is-invalid @enderror"
                                   @change="version = ($event.target.files[0]?.name.match(/v\d+(\.\d+)*/i)?.[0] ?? version).toLowerCase()">
                            @error('file')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="mb-3">
                            <label for="version" class="form-label">Version</label>
                            <input id="version" type="text" name="version" maxlength="20" required placeholder="e.g. v1.5" x-model="version"
                                   class="form-control @error('version') is-invalid @enderror">
                            @error('version')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <button type="submit" class="btn btn-primary" :disabled="submitting">
                            <span class="spinner-border spinner-border-sm me-1" x-show="submitting" x-cloak aria-hidden="true"></span>
                            Upload template
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection
