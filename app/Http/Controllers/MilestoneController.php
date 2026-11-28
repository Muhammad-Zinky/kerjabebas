<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\Milestone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MilestoneController extends Controller
{
    public function store(Request $request, Contract $contract): RedirectResponse
    {
        $this->authorize('manageMilestones', $contract);

        if ($contract->status !== 'active') {
            return back()->withErrors(['milestone' => 'Milestone hanya dapat ditambahkan pada kontrak aktif.']);
        }

        $validated = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:200'],
            'description' => ['nullable', 'string', 'max:3000'],
            'amount' => ['required', 'integer', 'min:1000'],
            'due_date' => ['nullable', 'date'],
        ]);

        $contract->milestones()->create([
            'title' => $validated['title'],
            'description' => $validated['description'] ?? null,
            'amount' => $validated['amount'],
            'due_date' => $validated['due_date'] ?? null,
            'status' => 'pending',
        ]);

        return redirect()->route('contracts.show', $contract)
            ->with('status', 'Milestone baru berhasil ditambahkan.');
    }

    public function start(Contract $contract, Milestone $milestone): RedirectResponse
    {
        $this->authorize('submitDeliverable', $contract);
        $this->ensureMilestoneBelongsToContract($contract, $milestone);

        if ($milestone->status !== 'pending') {
            return back()->withErrors(['milestone' => 'Hanya milestone berstatus pending yang dapat dimulai.']);
        }

        $milestone->update(['status' => 'in_progress']);

        return redirect()->route('contracts.show', $contract)
            ->with('status', 'Milestone dimulai.');
    }

    public function submitDeliverable(Request $request, Contract $contract, Milestone $milestone): RedirectResponse
    {
        $this->authorize('submitDeliverable', $contract);
        $this->ensureMilestoneBelongsToContract($contract, $milestone);

        if (! in_array($milestone->status, ['pending', 'in_progress', 'revision'], true)) {
            return back()->withErrors(['deliverable' => 'Milestone tidak berada pada status yang menerima deliverable.']);
        }

        $validated = $request->validate([
            'deliverable_url' => ['nullable', 'url', 'max:500'],
            'deliverable_file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,zip,png,jpg,jpeg,webp,txt,md,doc,docx,xls,xlsx'],
        ]);

        if (empty($validated['deliverable_url']) && ! $request->hasFile('deliverable_file')) {
            return back()
                ->withErrors(['deliverable_url' => 'Masukkan URL deliverable atau unggah file hasil kerja.'])
                ->withInput();
        }

        $deliverableValue = $validated['deliverable_url'] ?? null;

        if ($request->hasFile('deliverable_file')) {
            $deliverableValue = $request->file('deliverable_file')->store(
                'deliverables/' . $contract->id,
                'local'
            );
        }

        $milestone->update([
            'deliverable_url' => $deliverableValue,
            'status' => 'in_review',
        ]);

        return redirect()->route('contracts.show', $contract)
            ->with('status', 'Hasil kerja berhasil dikirim untuk direview Client.');
    }

    public function review(Request $request, Contract $contract, Milestone $milestone): RedirectResponse
    {
        $this->authorize('manageMilestones', $contract);
        $this->ensureMilestoneBelongsToContract($contract, $milestone);

        if ($milestone->status !== 'in_review') {
            return back()->withErrors(['review' => 'Hanya milestone berstatus in_review yang dapat direview.']);
        }

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'revision'])],
        ]);

        $newStatus = $validated['decision'] === 'approve' ? 'approved' : 'revision';
        $milestone->update(['status' => $newStatus]);

        $message = $newStatus === 'approved'
            ? 'Milestone disetujui! Anda kini dapat mengunggah bukti transfer P2P.'
            : 'Permintaan revisi telah dikirim ke Freelancer.';

        return redirect()->route('contracts.show', $contract)->with('status', $message);
    }

    public function uploadPaymentProof(Request $request, Contract $contract, Milestone $milestone): RedirectResponse
    {
        $this->authorize('manageMilestones', $contract);
        $this->ensureMilestoneBelongsToContract($contract, $milestone);

        if ($milestone->status !== 'approved') {
            return back()->withErrors(['payment_proof' => 'Bukti transfer hanya dapat diunggah untuk milestone yang sudah approved.']);
        }

        $request->validate([
            'payment_proof' => ['required', 'file', 'max:10240', 'mimes:jpg,jpeg,png,webp,pdf'],
        ]);

        if ($milestone->payment_proof_path && Storage::disk('local')->exists($milestone->payment_proof_path)) {
            Storage::disk('local')->delete($milestone->payment_proof_path);
        }

        $path = $request->file('payment_proof')->store(
            'payment-proofs/' . $contract->id,
            'local'
        );

        $milestone->update(['payment_proof_path' => $path]);

        return redirect()->route('contracts.show', $contract)
            ->with('status', 'Bukti transfer P2P berhasil diunggah.');
    }

    public function viewPaymentProof(Contract $contract, Milestone $milestone): StreamedResponse
    {
        $this->authorize('view', $contract);
        $this->ensureMilestoneBelongsToContract($contract, $milestone);

        if (! $milestone->payment_proof_path || ! Storage::disk('local')->exists($milestone->payment_proof_path)) {
            abort(404);
        }

        return Storage::disk('local')->response($milestone->payment_proof_path);
    }

    public function viewDeliverable(Contract $contract, Milestone $milestone): StreamedResponse
    {
        $this->authorize('view', $contract);
        $this->ensureMilestoneBelongsToContract($contract, $milestone);

        if (
            ! $milestone->deliverable_url
            || Str::startsWith($milestone->deliverable_url, ['http://', 'https://'])
            || ! Storage::disk('local')->exists($milestone->deliverable_url)
        ) {
            abort(404);
        }

        return Storage::disk('local')->response($milestone->deliverable_url);
    }

    private function ensureMilestoneBelongsToContract(Contract $contract, Milestone $milestone): void
    {
        if ($milestone->contract_id !== $contract->id) {
            abort(404);
        }
    }
}
