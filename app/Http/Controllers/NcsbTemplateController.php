<?php

namespace App\Http\Controllers;

use App\Exceptions\TemplateValidationException;
use App\Http\Requests\StoreNcsbTemplateRequest;
use App\Models\NcsbTemplate;
use App\Services\NcsbTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * NCSB template versions: list, upload, review and choose the current one (DECISIONS D-70, D-71).
 */
class NcsbTemplateController extends Controller
{
    public function index(): View
    {
        Gate::authorize('viewAny', NcsbTemplate::class);

        return view('templates.index', [
            'templates' => NcsbTemplate::query()->with('uploader')->orderByDesc('is_current')->orderByDesc('id')->get(),
        ]);
    }

    public function store(StoreNcsbTemplateRequest $request, NcsbTemplateService $templates): RedirectResponse
    {
        try {
            $template = $templates->register($request->file('file'), $request->validated('version'), $request->user());
        } catch (TemplateValidationException $exception) {
            return back()
                ->withInput($request->safe()->only('version'))
                ->withErrors(['file' => $exception->getMessage()]);
        }

        return redirect()
            ->route('templates.show', $template)
            ->with('status', "NCSB {$template->version} was added and is now used for new assessments. Check the questions and thresholds below against the toolkit.");
    }

    public function show(NcsbTemplate $template): View
    {
        Gate::authorize('viewAny', NcsbTemplate::class);

        return view('templates.show', ['template' => $template->load(['elements', 'uploader'])]);
    }

    public function makeCurrent(Request $request, NcsbTemplate $template, NcsbTemplateService $templates): RedirectResponse
    {
        Gate::authorize('update', $template);

        $templates->makeCurrent($template, $request->user());

        return redirect()
            ->route('templates.index')
            ->with('status', "New assessments now use NCSB {$template->version}.");
    }
}
