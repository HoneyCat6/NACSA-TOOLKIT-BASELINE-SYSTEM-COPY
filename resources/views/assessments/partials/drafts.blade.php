<h2 class="h5">In progress</h2>
<div class="list-group shadow-sm mb-4">
    @foreach ($drafts as $draft)
        @php($applicable = $draft->applicableElements())
        <a href="{{ route('assessments.drafts.show', $draft) }}" class="list-group-item list-group-item-action d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span>
                <strong>{{ $draft->cycle_label }}</strong>
                <span class="small text-muted d-block">
                    NCSB {{ $draft->template->version }}{{ $draft->sector ? ' · '.$draft->sector->name : '' }}
                    · last saved by {{ $draft->editor->name }} on {{ $draft->updated_at->format('j M Y, H:i') }}
                </span>
            </span>
            <span class="small">{{ $applicable->filter($draft->isAnswered(...))->count() }} of {{ $applicable->count() }} elements complete</span>
        </a>
    @endforeach
</div>
