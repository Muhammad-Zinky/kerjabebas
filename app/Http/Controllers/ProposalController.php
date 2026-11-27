<?php

namespace App\Http\Controllers;

use App\Models\Job;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProposalController extends Controller
{
    public function store(Request $request, Job $job): RedirectResponse
    {
        $this->authorize('create', [Proposal::class, $job]);

        $validated = $request->validate([
            'cover_letter' => ['required', 'string', 'min:20', 'max:5000'],
            'bid_amount' => ['required', 'integer', 'min:1000'],
            'estimated_days' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $result = DB::transaction(function () use ($request, $job, $validated): string {
            /** @var User $freelancer */
            $freelancer = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();

            if ($freelancer->daily_quota_remaining <= 0) {
                return 'quota_exhausted';
            }

            $alreadyApplied = Proposal::query()
                ->where('job_id', $job->id)
                ->where('freelancer_id', $freelancer->id)
                ->exists();

            if ($alreadyApplied) {
                return 'already_applied';
            }

            Proposal::create([
                'job_id' => $job->id,
                'freelancer_id' => $freelancer->id,
                'cover_letter' => $validated['cover_letter'],
                'bid_amount' => $validated['bid_amount'],
                'estimated_days' => $validated['estimated_days'],
                'status' => 'submitted',
            ]);

            $freelancer->decrement('daily_quota_remaining');

            return 'ok';
        });

        if ($result === 'quota_exhausted') {
            return back()
                ->withErrors(['quota' => 'Kuota lamaran harian Anda (5/hari) sudah habis. Kuota akan direset pukul 00:00.'])
                ->withInput();
        }

        if ($result === 'already_applied') {
            return back()
                ->withErrors(['proposal' => 'Anda sudah mengirim proposal untuk lowongan ini.']);
        }

        return redirect()->route('jobs.show', $job)
            ->with('status', 'Proposal berhasil dikirim. Kuota harian berkurang 1.');
    }

    public function updateStatus(Request $request, Proposal $proposal): RedirectResponse
    {
        $this->authorize('shortlist', $proposal);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['submitted', 'shortlisted', 'rejected'])],
        ]);

        $proposal->update([
            'status' => $validated['status'],
        ]);

        return back()->with('status', 'Status proposal diperbarui menjadi ' . $validated['status'] . '.');
    }
}
