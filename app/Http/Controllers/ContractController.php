<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContractController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        $query = Contract::query()
            ->with(['job:id,title,slug', 'client:id,name,username', 'freelancer:id,name,username'])
            ->withCount('milestones')
            ->latest();

        if ($user->role !== 'admin') {
            $query->where(function ($q) use ($user): void {
                $q->where('client_id', $user->id)
                    ->orWhere('freelancer_id', $user->id);
            });
        }

        return view('contracts.index', [
            'contracts' => $query->paginate(15),
        ]);
    }

    public function show(Contract $contract): View
    {
        $this->authorize('view', $contract);

        $contract->load([
            'job:id,title,slug,budget_type',
            'client:id,name,username,email,karma_score',
            'freelancer:id,name,username,email,karma_score',
            'milestones' => fn ($q) => $q->orderBy('id'),
        ]);

        return view('contracts.show', [
            'contract' => $contract,
        ]);
    }

    public function invoice(Contract $contract): View
    {
        $this->authorize('view', $contract);

        $contract->load([
            'job:id,title,slug,budget_type',
            'client:id,name,username,email',
            'freelancer:id,name,username,email',
            'milestones' => fn ($q) => $q->orderBy('id'),
        ]);

        $approvedMilestones = $contract->milestones->where('status', 'approved')->values();
        $totalApproved = $approvedMilestones->sum('amount');
        $totalPaid = $approvedMilestones->filter(fn ($m) => ! empty($m->payment_proof_path))->sum('amount');

        return view('contracts.invoice', [
            'contract' => $contract,
            'approvedMilestones' => $approvedMilestones,
            'totalApproved' => $totalApproved,
            'totalPaid' => $totalPaid,
        ]);
    }

    public function complete(Contract $contract): RedirectResponse
    {
        $this->authorize('manageMilestones', $contract);

        if ($contract->status !== 'active') {
            return back()->withErrors(['contract' => 'Hanya kontrak aktif yang dapat diselesaikan.']);
        }

        $contract->update([
            'status' => 'completed',
            'completed_at' => now(),
        ]);

        $contract->job?->update(['status' => 'closed']);

        return redirect()->route('contracts.show', $contract)
            ->with('status', 'Kontrak ditandai selesai.');
    }
}
