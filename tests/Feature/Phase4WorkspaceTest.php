<?php

namespace Tests\Feature;

use App\Models\Contract;
use App\Models\Job;
use App\Models\Milestone;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class Phase4WorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_client_can_accept_proposal_and_redirect_to_contract_workspace(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $freelancer = User::factory()->create(['role' => 'freelancer']);
        $otherFreelancer = User::factory()->create(['role' => 'freelancer']);

        $job = Job::create([
            'client_id' => $client->id,
            'title' => 'Build Laravel Portal',
            'slug' => 'build-laravel-portal',
            'description' => 'Need a clean Laravel portal.',
            'budget_type' => 'fixed',
            'budget_min' => 2000000,
            'budget_max' => 4000000,
            'status' => 'open',
        ]);

        $proposal = Proposal::create([
            'job_id' => $job->id,
            'freelancer_id' => $freelancer->id,
            'cover_letter' => 'Saya berpengalaman 5 tahun membangun aplikasi Laravel.',
            'bid_amount' => 3000000,
            'estimated_days' => 14,
            'status' => 'submitted',
        ]);

        $otherProposal = Proposal::create([
            'job_id' => $job->id,
            'freelancer_id' => $otherFreelancer->id,
            'cover_letter' => 'Saya juga siap mengerjakan proyek ini dengan cepat.',
            'bid_amount' => 3500000,
            'estimated_days' => 10,
            'status' => 'submitted',
        ]);

        $response = $this->actingAs($client)
            ->post(route('proposals.accept', $proposal));

        $contract = Contract::where('job_id', $job->id)->first();
        $this->assertNotNull($contract);

        $response->assertRedirect(route('contracts.show', $contract));

        $this->assertSame('accepted', $proposal->fresh()->status);
        $this->assertSame('rejected', $otherProposal->fresh()->status);
        $this->assertSame('in_progress', $job->fresh()->status);
        $this->assertSame(3000000, $contract->agreed_amount);
    }

    public function test_unauthorized_user_gets_403_on_contract_workspace_and_invoice(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $freelancer = User::factory()->create(['role' => 'freelancer']);
        $stranger = User::factory()->create(['role' => 'freelancer']);

        $job = Job::create([
            'client_id' => $client->id,
            'title' => 'Private Contract Job',
            'slug' => 'private-contract-job',
            'description' => 'Secret project.',
            'budget_type' => 'fixed',
            'budget_min' => 1000000,
            'budget_max' => 2000000,
            'status' => 'in_progress',
        ]);

        $contract = Contract::create([
            'job_id' => $job->id,
            'client_id' => $client->id,
            'freelancer_id' => $freelancer->id,
            'agreed_amount' => 1500000,
            'status' => 'active',
        ]);

        $this->actingAs($stranger)
            ->get(route('contracts.show', $contract))
            ->assertForbidden();

        $this->actingAs($stranger)
            ->get(route('contracts.invoice', $contract))
            ->assertForbidden();
    }

    public function test_full_milestone_deliverable_approve_payment_proof_and_invoice_flow(): void
    {
        Storage::fake('local');

        $client = User::factory()->create(['role' => 'client']);
        $freelancer = User::factory()->create(['role' => 'freelancer']);

        $job = Job::create([
            'client_id' => $client->id,
            'title' => 'E-Commerce API',
            'slug' => 'e-commerce-api',
            'description' => 'REST API for store.',
            'budget_type' => 'fixed',
            'budget_min' => 5000000,
            'budget_max' => 5000000,
            'status' => 'in_progress',
        ]);

        $contract = Contract::create([
            'job_id' => $job->id,
            'client_id' => $client->id,
            'freelancer_id' => $freelancer->id,
            'agreed_amount' => 5000000,
            'status' => 'active',
        ]);

        // 1. Client adds a milestone
        $this->actingAs($client)
            ->post(route('milestones.store', $contract), [
                'title' => 'Tahap 1: Auth & Product API',
                'description' => 'Endpoints login dan katalog.',
                'amount' => 2500000,
                'due_date' => '2026-12-15',
            ])
            ->assertRedirect(route('contracts.show', $contract));

        $milestone = Milestone::where('contract_id', $contract->id)->firstOrFail();
        $this->assertSame('pending', $milestone->status);

        // 2. Freelancer submits deliverable URL
        $this->actingAs($freelancer)
            ->post(route('milestones.deliverable', [$contract, $milestone]), [
                'deliverable_url' => 'https://github.com/example/repo/pull/1',
            ])
            ->assertRedirect(route('contracts.show', $contract));

        $milestone->refresh();
        $this->assertSame('in_review', $milestone->status);
        $this->assertSame('https://github.com/example/repo/pull/1', $milestone->deliverable_url);

        // 3. Client approves milestone
        $this->actingAs($client)
            ->patch(route('milestones.review', [$contract, $milestone]), [
                'decision' => 'approve',
            ])
            ->assertRedirect(route('contracts.show', $contract));

        $this->assertSame('approved', $milestone->fresh()->status);

        // 4. Client uploads P2P payment proof
        $proofFile = UploadedFile::fake()->create('bukti-transfer.png', 120, 'image/png');
        $this->actingAs($client)
            ->post(route('milestones.payment-proof', [$contract, $milestone]), [
                'payment_proof' => $proofFile,
            ])
            ->assertRedirect(route('contracts.show', $contract));

        $milestone->refresh();
        $this->assertNotNull($milestone->payment_proof_path);
        Storage::disk('local')->assertExists($milestone->payment_proof_path);

        // Freelancer can view payment proof
        $this->actingAs($freelancer)
            ->get(route('milestones.payment-proof.view', [$contract, $milestone]))
            ->assertOk();

        // 5. Invoice page renders approved milestone and print UI
        $this->actingAs($client)
            ->get(route('contracts.invoice', $contract))
            ->assertOk()
            ->assertSee('INVOICE')
            ->assertSee('Tahap 1: Auth & Product API')
            ->assertSee('2.500.000')
            ->assertSee('Lunas (P2P)');
    }
}
