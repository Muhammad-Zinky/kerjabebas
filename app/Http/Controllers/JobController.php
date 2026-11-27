<?php

namespace App\Http\Controllers;

use App\DTOs\JobFilterDto;
use App\Models\Job;
use App\Models\Tag;
use App\Services\MarkdownService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class JobController extends Controller
{
    public function index(Request $request): View
    {
        $filters = JobFilterDto::fromRequest($request);

        $query = Job::query()
            ->with(['client:id,username,karma_score', 'tags:id,name,slug'])
            ->withCount('proposals')
            ->where('status', 'open');

        if ($filters->tag !== '') {
            $query->whereHas('tags', fn ($q) => $q->where('slug', $filters->tag));
        }

        if ($filters->budgetType !== '') {
            $query->where('budget_type', $filters->budgetType);
        }

        if ($filters->budgetMin !== null) {
            $query->where('budget_max', '>=', $filters->budgetMin);
        }

        if ($filters->budgetMax !== null) {
            $query->where('budget_min', '<=', $filters->budgetMax);
        }

        if ($filters->search !== '') {
            $driver = DB::connection()->getDriverName();
            if ($driver === 'pgsql') {
                $query->whereRaw(
                    "to_tsvector('simple', coalesce(title, '') || ' ' || coalesce(description, '')) @@ plainto_tsquery('simple', ?)",
                    [$filters->search]
                );
            } else {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $filters->search) . '%';
                $query->where(function ($q) use ($term): void {
                    $q->where('title', 'like', $term)
                        ->orWhere('description', 'like', $term);
                });
            }
        }

        return view('jobs.index', [
            'jobs' => $query->latest()->paginate(25)->withQueryString(),
            'tags' => Tag::query()->orderBy('name')->get(),
            'filters' => $filters,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Job::class);

        return view('jobs.create', [
            'tags' => Tag::query()->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Job::class);

        $validated = $this->validateJob($request);

        $slugBase = Str::slug($validated['title']) ?: 'job';
        $slug = $slugBase . '-' . Str::lower(Str::random(6));

        $job = Job::create([
            'client_id' => $request->user()->id,
            'title' => $validated['title'],
            'slug' => $slug,
            'description' => $validated['description'],
            'budget_type' => $validated['budget_type'],
            'budget_min' => $validated['budget_min'],
            'budget_max' => $validated['budget_max'],
            'status' => 'open',
        ]);

        $this->syncTags($job, $validated['tags_input'] ?? '', $validated['tag_ids'] ?? []);

        return redirect()->route('jobs.show', $job)
            ->with('status', 'Lowongan berhasil dipublikasikan.');
    }

    public function show(Request $request, Job $job, MarkdownService $markdown): View
    {
        $job->load(['client:id,name,username,karma_score', 'tags:id,name,slug'])
            ->loadCount('proposals');

        $user = $request->user();
        $isOwner = $user !== null && ($user->id === $job->client_id || $user->role === 'admin');

        $proposals = $isOwner
            ? $job->proposals()->with('freelancer:id,name,username,karma_score')->latest()->get()
            : collect();

        $myProposal = ($user !== null && $user->role === 'freelancer')
            ? $job->proposals()->where('freelancer_id', $user->id)->first()
            : null;

        return view('jobs.show', [
            'job' => $job,
            'descriptionHtml' => $markdown->toSafeHtml($job->description),
            'isOwner' => $isOwner,
            'proposals' => $proposals,
            'myProposal' => $myProposal,
        ]);
    }

    public function edit(Job $job): View
    {
        $this->authorize('update', $job);

        $job->load('tags:id,name');

        return view('jobs.edit', [
            'job' => $job,
            'tags' => Tag::query()->orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('update', $job);

        $validated = $this->validateJob($request, isUpdate: true);

        $job->update([
            'title' => $validated['title'],
            'description' => $validated['description'],
            'budget_type' => $validated['budget_type'],
            'budget_min' => $validated['budget_min'],
            'budget_max' => $validated['budget_max'],
            'status' => $validated['status'] ?? $job->status,
        ]);

        $this->syncTags($job, $validated['tags_input'] ?? '', $validated['tag_ids'] ?? []);

        return redirect()->route('jobs.show', $job)
            ->with('status', 'Lowongan berhasil diperbarui.');
    }

    public function destroy(Job $job): RedirectResponse
    {
        $this->authorize('delete', $job);

        $job->delete();

        return redirect()->route('jobs.index')
            ->with('status', 'Lowongan berhasil dihapus.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateJob(Request $request, bool $isUpdate = false): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:180'],
            'description' => ['required', 'string', 'max:20000'],
            'budget_type' => ['required', Rule::in(['fixed', 'hourly'])],
            'budget_min' => ['required', 'integer', 'min:0'],
            'budget_max' => ['required', 'integer', 'gte:budget_min'],
            'tag_ids' => ['nullable', 'array'],
            'tag_ids.*' => ['integer', 'exists:tags,id'],
            'tags_input' => ['nullable', 'string', 'max:200'],
        ];

        if ($isUpdate) {
            $rules['status'] = ['nullable', Rule::in(['open', 'in_progress', 'closed'])];
        }

        return $request->validate($rules);
    }

    /**
     * @param  array<int, int|string>  $tagIds
     */
    private function syncTags(Job $job, string $tagsInput, array $tagIds): void
    {
        $ids = array_map('intval', $tagIds);

        if (trim($tagsInput) !== '') {
            $names = explode(',', $tagsInput)
                |> (fn (array $items): array => array_map('trim', $items))
                |> (fn (array $items): array => array_filter($items, fn (string $v): bool => $v !== ''));

            foreach (array_slice($names, 0, 5) as $name) {
                $slug = Str::slug($name);
                if ($slug === '') {
                    continue;
                }
                $tag = Tag::firstOrCreate(['slug' => $slug], ['name' => $name]);
                $ids[] = $tag->id;
            }
        }

        $job->tags()->sync(array_unique($ids));
    }
}
