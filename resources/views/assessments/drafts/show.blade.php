@extends('layouts.app')

@section('title', $draft->cycle_label)

@push('styles')
    <style>
        .draft-status { position: sticky; top: 0; z-index: 1020; }
        .draft-sections { max-height: calc(100vh - 8rem); overflow-y: auto; }
        .draft-question + .draft-question { border-top: 1px solid var(--bs-border-color); }
        @media (min-width: 992px) {
            .draft-nav { position: sticky; top: 5rem; }
        }
        @media (max-width: 991.98px) {
            .draft-sections { max-height: 14rem; }
        }
    </style>
@endpush

@section('content')
    <div x-data="assessmentDraft({{ Js::from($state) }})" @beforeunload.window="warnIfUnsaved($event)">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <h1 class="h3 mb-1">{{ $draft->cycle_label }} <span class="badge text-bg-secondary align-middle fs-6">Draft</span></h1>
                <p class="text-muted small mb-0">
                    NCSB {{ $draft->template->version }}
                    @if ($draft->sector)
                        · {{ $draft->sector->name }}
                    @endif
                    · started by {{ $draft->creator->name }}
                    · last saved by {{ $draft->editor->name }} on {{ $draft->updated_at->format('j M Y, H:i') }}
                </p>
            </div>
            <a href="{{ route('assessments.index') }}" class="btn btn-outline-secondary btn-sm">All assessments</a>
        </div>

        <div class="draft-status card shadow-sm mb-3">
            <div class="card-body py-2">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                    <span><strong x-text="completeCount()"></strong> of {{ count($state['elements']) }} elements complete</span>
                    <span role="status">
                        <span x-show="status === 'saved'" class="text-muted">Saved <span x-text="savedAt"></span></span>
                        <span x-show="status === 'pending' || status === 'saving'" x-cloak class="text-muted">Saving…</span>
                        <span x-show="status === 'error'" x-cloak class="text-danger">
                            <span x-text="error"></span>
                            <button type="button" class="btn btn-sm btn-danger ms-2" @click="save()">Try again</button>
                        </span>
                    </span>
                </div>
                <div class="progress mt-1" style="height: .4rem;" role="progressbar" aria-label="Elements complete"
                     :aria-valuenow="completeCount()" aria-valuemin="0" aria-valuemax="{{ count($state['elements']) }}">
                    <div class="progress-bar" :style="{ width: (elements.length ? completeCount() / elements.length * 100 : 100) + '%' }"></div>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-lg-4 col-xl-3">
                <nav class="draft-nav card shadow-sm" aria-label="Questionnaire sections">
                    <div class="draft-sections list-group list-group-flush">
                        @foreach ($sections as $index => $section)
                            <button type="button" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center gap-2"
                                    :class="{ active: current === {{ $index }} }" :aria-current="current === {{ $index }} ? 'true' : null" @click="open({{ $index }})">
                                <span class="small text-start">{{ $section->first()->category }}</span>
                                <span class="badge" :class="sectionComplete({{ $index }}) ? 'text-bg-success' : 'text-bg-light border'">
                                    <span x-text="sectionCount({{ $index }})"></span>/{{ $section->count() }}<span class="visually-hidden"> elements complete</span>
                                </span>
                            </button>
                        @endforeach
                        @if ($constructs->isNotEmpty())
                            <button type="button" class="list-group-item list-group-item-action small text-start" :class="{ active: current === {{ $sections->count() }} }"
                                    @click="open({{ $sections->count() }})">Sector-specific ratings</button>
                        @endif
                        <button type="button" class="list-group-item list-group-item-action fw-semibold small text-start" :class="{ active: current === review }"
                                @click="open(review)">Review and submit</button>
                    </div>
                </nav>
            </div>

            <div class="col-lg-8 col-xl-9" x-ref="content" tabindex="-1" style="outline: none;">
                @foreach ($sections as $index => $section)
                    <section x-show="current === {{ $index }}" x-cloak aria-labelledby="section-{{ $index }}">
                        <h2 class="h5 mb-1" id="section-{{ $index }}">{{ $section->first()->category }}</h2>
                        <p class="small text-muted">Answer in order. After a "No", the rest of that element is skipped, as in the toolkit. If something does not apply, answer "No".</p>

                        @foreach ($section as $element)
                            <div class="card shadow-sm mb-3" id="element-{{ $element->code }}">
                                <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-start gap-2">
                                    <div>
                                        <h3 class="h6 mb-0">{{ $element->code }} · {{ $element->name }}</h3>
                                        <div class="small text-muted">{{ $element->domain->label() }} — {{ $element->description }}</div>
                                    </div>
                                    <span class="badge border" :style="badge('{{ $element->code }}').style" x-text="badge('{{ $element->code }}').text"></span>
                                </div>
                                <div class="card-body py-0">
                                    @foreach ($element->questions as $position => $question)
                                        @php($name = $element->code.'-'.$position)
                                        <div class="draft-question py-3 d-sm-flex justify-content-between align-items-center gap-3"
                                             role="group" aria-labelledby="{{ $name }}-label">
                                            <div id="{{ $name }}-label" class="mb-2 mb-sm-0" :class="{ 'text-muted': ! isOpen('{{ $element->code }}', {{ $position }}) }">
                                                {{ $question }}
                                                <span class="small fst-italic" x-show="isSkipped('{{ $element->code }}', {{ $position }})" x-cloak>(skipped)</span>
                                            </div>
                                            <div class="btn-group flex-shrink-0">
                                                <input type="radio" class="btn-check" name="{{ $name }}" id="{{ $name }}-yes" autocomplete="off"
                                                       :disabled="! isOpen('{{ $element->code }}', {{ $position }})"
                                                       :checked="shown('{{ $element->code }}', {{ $position }}) === true"
                                                       @change="answer('{{ $element->code }}', {{ $position }}, true)">
                                                <label class="btn btn-outline-success" for="{{ $name }}-yes">Yes</label>
                                                <input type="radio" class="btn-check" name="{{ $name }}" id="{{ $name }}-no" autocomplete="off"
                                                       :disabled="! isOpen('{{ $element->code }}', {{ $position }})"
                                                       :checked="shown('{{ $element->code }}', {{ $position }}) === false"
                                                       @change="answer('{{ $element->code }}', {{ $position }}, false)">
                                                <label class="btn btn-outline-danger" for="{{ $name }}-no">No</label>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </section>
                @endforeach

                @if ($constructs->isNotEmpty())
                    <section x-show="current === {{ $sections->count() }}" x-cloak aria-labelledby="section-sector">
                        <h2 class="h5 mb-1" id="section-sector">Sector-specific ratings</h2>
                        <p class="small text-muted">Extra constructs for {{ $draft->sector->name }}. They are scored separately and can be left unassessed.</p>
                        <div class="card shadow-sm mb-3">
                            <div class="card-body">
                                @foreach ($constructs as $construct)
                                    <div class="mb-3">
                                        <label for="construct-level-{{ $construct->id }}" class="form-label mb-1">{{ $construct->code }} · {{ $construct->name }}</label>
                                        <p class="small text-muted text-break mb-1" id="construct-requirement-{{ $construct->id }}">{{ $construct->requirement }}</p>
                                        <select id="construct-level-{{ $construct->id }}" class="form-select form-select-sm"
                                                aria-describedby="construct-requirement-{{ $construct->id }}"
                                                x-model="levels[{{ $construct->id }}]" @change="rate({{ $construct->id }})">
                                            <option value="">Unassessed</option>
                                            @foreach (App\Enums\MaturityLevel::cases() as $level)
                                                <option value="{{ $level->value }}">{{ $level->value }} · {{ $level->label() }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </section>
                @endif

                <section x-show="current === review" x-cloak aria-labelledby="section-review">
                    <h2 class="h5" id="section-review">Review and submit</h2>

                    @foreach (['answers', 'sector_levels'] as $field)
                        @error($field)
                            <div class="alert alert-danger" role="alert">{{ $message }}</div>
                        @enderror
                    @endforeach

                    <div class="alert alert-warning" x-show="completeCount() < elements.length">
                        <p class="mb-2">Answer these elements before submitting:</p>
                        <div class="d-flex flex-wrap gap-2">
                            <template x-for="element in elements.filter((element) => ! complete(element.code))" :key="element.code">
                                <button type="button" class="btn btn-sm btn-outline-dark" @click="openElement(element.code)" x-text="element.code + ' ' + element.name"></button>
                            </template>
                        </div>
                    </div>

                    @if ($notApplicable->isNotEmpty())
                        <p class="small text-muted">Marked N/A for {{ $draft->sector->name }} and left out: {{ $notApplicable->pluck('code')->join(', ') }}.</p>
                    @endif

                    <div class="card shadow-sm">
                        <form method="POST" action="{{ route('assessments.drafts.submit', $draft) }}" class="card-body" @submit.prevent="submit($event.target)">
                            @csrf
                            <div class="row g-3 mb-3">
                                <div class="col-sm-7">
                                    <label for="cycle_label" class="form-label">Cycle label</label>
                                    <input id="cycle_label" type="text" name="cycle_label" value="{{ old('cycle_label', $draft->cycle_label) }}" maxlength="50" required
                                           class="form-control @error('cycle_label') is-invalid @enderror">
                                    @error('cycle_label')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                                <div class="col-sm-5">
                                    <label for="assessment_date" class="form-label">Assessment date</label>
                                    <input id="assessment_date" type="date" name="assessment_date" value="{{ old('assessment_date', $draft->assessment_date->toDateString()) }}"
                                           max="{{ today()->toDateString() }}" required
                                           class="form-control @error('assessment_date') is-invalid @enderror">
                                    @error('assessment_date')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <p class="small text-muted">Submitting scores the assessment, updates trends and alerts, and marks open deadlines as met. Answers cannot be changed afterwards.</p>
                            <button type="submit" class="btn btn-primary" :disabled="submitting || completeCount() < elements.length">
                                <span class="spinner-border spinner-border-sm me-1" x-show="submitting" x-cloak aria-hidden="true"></span>
                                Submit and score
                            </button>
                        </form>
                    </div>

                    <form method="POST" action="{{ route('assessments.drafts.destroy', $draft) }}" class="mt-3 text-end"
                          @submit="if (confirm({{ Js::from("Discard {$draft->cycle_label} and all its answers? This cannot be undone.") }})) { leaving = true } else { $event.preventDefault() }">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger">Discard draft</button>
                    </form>
                </section>

                <div class="d-flex justify-content-between mt-3" x-show="current < review">
                    <button type="button" class="btn btn-outline-secondary" :disabled="current === 0" @click="open(current - 1)">Previous</button>
                    <button type="button" class="btn btn-primary" @click="open(current + 1)" x-text="current + 1 === review ? 'Review and submit' : 'Next section'">Next section</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        function assessmentDraft(state) {
            return {
                elements: state.elements,
                answers: state.answers,
                levels: state.levels,
                savedAt: state.saved_at,
                // The last page: after every section and, when the sector has any, its extra constructs.
                review: state.sections.length + (Object.keys(state.levels).length > 0 ? 1 : 0),
                current: 0,
                status: 'saved',
                error: '',
                submitting: false,
                leaving: false,
                sessionEnded: false,
                dirtyElements: new Set(),
                dirtyLevels: new Set(),
                timer: null,
                request: null,

                init() {
                    const unfinished = state.sections.findIndex((codes, index) => ! this.sectionComplete(index));
                    this.current = state.open_review || unfinished === -1 ? this.review : unfinished;
                },

                // Answers up to the first "No" or gap. Later ones stay in this.answers, so changing a "No" back restores them.
                counted(code) {
                    const answers = this.answers[code];
                    const end = answers.findIndex((answer) => answer !== true);

                    return end === -1 ? answers : answers.map((answer, index) => index <= end ? answer : null);
                },

                shown(code, index) { return this.counted(code)[index]; },
                isOpen(code, index) { return this.answers[code].slice(0, index).every((answer) => answer === true); },
                isSkipped(code, index) { return this.counted(code).slice(0, index).includes(false); },
                complete(code) { return this.counted(code).includes(false) || this.answers[code].every((answer) => answer === true); },
                completeCount() { return this.elements.filter((element) => this.complete(element.code)).length; },
                sectionCount(index) { return state.sections[index].filter((code) => this.complete(code)).length; },
                sectionComplete(index) { return this.sectionCount(index) === state.sections[index].length; },

                badge(code) {
                    if (! this.complete(code)) {
                        return { text: 'Not complete', style: 'background: #f8f9fa; color: #212529' };
                    }

                    const yes = this.counted(code).filter((answer) => answer === true).length;
                    const thresholds = this.elements.find((element) => element.code === code).thresholds;
                    const level = state.maturity_levels[thresholds.filter((minimum) => yes >= minimum).length];

                    return { text: level.label, style: `background: ${level.colour}; color: ${level.text_colour}` };
                },

                open(index) {
                    this.current = index;
                    this.$nextTick(() => {
                        window.scrollTo({ top: 0 });
                        this.$refs.content.focus({ preventScroll: true });
                    });
                },

                openElement(code) {
                    this.current = state.sections.findIndex((codes) => codes.includes(code));
                    this.$nextTick(() => document.getElementById(`element-${code}`).scrollIntoView({ block: 'center' }));
                },

                answer(code, index, value) {
                    this.answers[code][index] = value;
                    this.dirtyElements.add(code);
                    this.queueSave();
                },

                rate(id) {
                    this.dirtyLevels.add(id);
                    this.queueSave();
                },

                queueSave() {
                    this.status = 'pending';
                    clearTimeout(this.timer);
                    this.timer = setTimeout(() => this.save(), 600);
                },

                hasChanges() { return this.dirtyElements.size > 0 || this.dirtyLevels.size > 0; },

                // One request at a time, so an older answer can never arrive after a newer one.
                async save() {
                    clearTimeout(this.timer);

                    while (this.request) {
                        await this.request;
                    }

                    if (! this.hasChanges()) {
                        return true;
                    }

                    this.request = this.send();
                    const saved = await this.request;
                    this.request = null;

                    return saved;
                },

                async send() {
                    const codes = [...this.dirtyElements];
                    const ids = [...this.dirtyLevels];
                    this.dirtyElements.clear();
                    this.dirtyLevels.clear();
                    this.status = 'saving';

                    try {
                        const response = await fetch(state.save_url, {
                            method: 'PATCH',
                            headers: {
                                'Content-Type': 'application/json',
                                Accept: 'application/json',
                                'X-XSRF-TOKEN': this.csrfToken(),
                            },
                            body: JSON.stringify({
                                answers: Object.fromEntries(codes.map((code) => [code, this.counted(code)])),
                                sector_levels: Object.fromEntries(ids.map((id) => [id, this.levels[id] === '' ? null : Number(this.levels[id])])),
                            }),
                        });

                        if (! response.ok) {
                            throw new Error(this.explain(response.status));
                        }

                        this.savedAt = (await response.json()).saved_at;
                        this.status = this.hasChanges() ? 'pending' : 'saved';

                        // The page's form tokens belong to the old session, so load fresh ones.
                        if (this.sessionEnded && ! this.hasChanges()) {
                            this.leaving = true;
                            window.location.reload();
                        }

                        return true;
                    } catch (exception) {
                        codes.forEach((code) => this.dirtyElements.add(code));
                        ids.forEach((id) => this.dirtyLevels.add(id));
                        this.status = 'error';
                        this.error = exception instanceof TypeError ? 'Not saved: no connection to the server.' : exception.message;

                        return false;
                    }
                },

                explain(status) {
                    if (status === 404) {
                        return 'Not saved: this draft has already been submitted or discarded.';
                    }

                    if (status === 422) {
                        return 'Not saved: the elements that apply have changed. Reload the page.';
                    }

                    // 405: the sign-in redirect answers a PATCH that way.
                    if ([401, 405, 419].includes(status)) {
                        this.sessionEnded = true;

                        return 'Not saved: your session ended. Sign in again in another tab, then try again here.';
                    }

                    return 'Not saved: something went wrong.';
                },

                // Read from the cookie each time: it stays valid after signing in again in another tab.
                csrfToken() {
                    const cookie = document.cookie.split('; ').find((part) => part.startsWith('XSRF-TOKEN='));

                    return cookie ? decodeURIComponent(cookie.slice('XSRF-TOKEN='.length)) : '';
                },

                async submit(form) {
                    this.submitting = true;

                    if (await this.save() && ! this.leaving) {
                        this.leaving = true;
                        form.submit();

                        return;
                    }

                    this.submitting = false;
                },

                warnIfUnsaved(event) {
                    if (! this.leaving && (this.hasChanges() || this.request)) {
                        event.preventDefault();
                    }
                },
            };
        }
    </script>
@endpush
