<?php

namespace Tests\Feature;

use App\Models\Job;
use App\Models\Proposal;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JobBoardAndProposalTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_board_renders_and_filters_by_tag_budget_and_search(): void
    {
        $client = User::factory()->create(['username' => 'client_jb', 'role' => 'client']);
        $phpTag = Tag::create(['name' => 'PHP', 'slug' => 'php']);
        $pyTag = Tag::create(['name' => 'Python', 'slug' => 'python']);

        $job1 = Job::create([
            'client_id' => $client->id,
            'title' => 'Laravel Inventory App',
            'slug' => 'laravel-inventory-app',
            'description' => 'Need fast SSR dashboard',
            'budget_type' => 'fixed',
            'budget_min' => 2000000,
            'budget_max' => 4000000,
            'status' => 'open',
        ]);
        $job1->tags()->attach($phpTag->id);

        $job2 = Job::create([
            'client_id' => $client->id,
            'title' => 'Python Data Scraper',
            'slug' => 'python-data-scraper',
            'description' => 'Hourly scraping job',
            'budget_type' => 'hourly',
            'budget_min' => 100000,
            'budget_max' => 150000,
            'status' => 'open',
        ]);
        $job2->tags()->attach($pyTag->id);

        $this->get('/')
            ->assertOk()
            ->assertSee('Laravel Inventory App')
            ->assertSee('Python Data Scraper');

        $this->get('/jobs?tag=php&budget_type=fixed&q=Inventory')
            ->assertOk()
            ->assertSee('Laravel Inventory App')
            ->assertDontSee('Python Data Scraper');
    }

    public function test_client_can_crud_job_and_markdown_is_xss_sanitized(): void
    {
        $client = User::factory()->create(['username' => 'client_crud', 'role' => 'client']);
        $freelancer = User::factory()->create(['username' => 'fl_no_job', 'role' => 'freelancer']);

        $this->actingAs($freelancer)
            ->get('/jobs/create')
            ->assertForbidden();

        $response = $this->actingAs($client)->post('/jobs', [
            'title' => 'Build Secure Portal',
            'budget_type' => 'fixed',
            'budget_min' => 3000000,
            'budget_max' => 5000000,
            'tags_input' => 'PHP, Security',
            'description' => "**Scope:**\n<script>alert('xss')</script>\n[bad](javascript:alert(1))",
        ]);

        $job = Job::where('title', 'Build Secure Portal')->firstOrFail();
        $response->assertRedirect('/jobs/' . $job->slug);

        $this->get('/jobs/' . $job->slug)
            ->assertOk()
            ->assertSee('<strong>Scope:</strong>', false)
            ->assertDontSee('<script>', false)
            ->assertDontSee('javascript:alert(1)', false);

        $this->actingAs($client)
            ->put('/jobs/' . $job->slug, [
                'title' => 'Build Secure Portal v2',
                'status' => 'open',
                'budget_type' => 'fixed',
                'budget_min' => 3500000,
                'budget_max' => 5500000,
                'description' => 'Updated clean description',
            ])
            ->assertRedirect('/jobs/' . $job->slug);

        $this->assertSame('Build Secure Portal v2', $job->fresh()->title);

        $this->actingAs($client)
            ->delete('/jobs/' . $job->slug)
            ->assertRedirect('/jobs');

        $this->assertDatabaseMissing('jobs', ['id' => $job->id]);
    }

    public function test_freelancer_proposal_decrements_daily_quota_and_blocks_when_zero(): void
    {
        $client = User::factory()->create(['username' => 'client_prop', 'role' => 'client']);
        $freelancer = User::factory()->create([
            'username' => 'fl_prop',
            'role' => 'freelancer',
            'daily_quota_remaining' => 1,
        ]);

        $job1 = Job::create([
            'client_id' => $client->id,
            'title' => 'Job One',
            'slug' => 'job-one',
            'description' => 'Desc 1',
            'budget_type' => 'fixed',
            'budget_min' => 1000000,
            'budget_max' => 2000000,
            'status' => 'open',
        ]);

        $job2 = Job::create([
            'client_id' => $client->id,
            'title' => 'Job Two',
            'slug' => 'job-two',
            'description' => 'Desc 2',
            'budget_type' => 'fixed',
            'budget_min' => 1000000,
            'budget_max' => 2000000,
            'status' => 'open',
        ]);

        $this->actingAs($freelancer)
            ->post('/jobs/' . $job1->slug . '/proposals', [
                'bid_amount' => 1500000,
                'estimated_days' => 5,
                'cover_letter' => 'Saya berpengalaman membangun aplikasi serupa dengan Laravel.',
            ])
            ->assertRedirect('/jobs/' . $job1->slug);

        $this->assertSame(0, $freelancer->fresh()->daily_quota_remaining);
        $this->assertDatabaseHas('proposals', [
            'job_id' => $job1->id,
            'freelancer_id' => $freelancer->id,
        ]);

        $this->actingAs($freelancer)
            ->post('/jobs/' . $job2->slug . '/proposals', [
                'bid_amount' => 1500000,
                'estimated_days' => 5,
                'cover_letter' => 'Proposal kedua yang seharusnya ditolak karena kuota habis.',
            ])
            ->assertSessionHasErrors('quota');

        $this->assertDatabaseMissing('proposals', [
            'job_id' => $job2->id,
            'freelancer_id' => $freelancer->id,
        ]);
    }

    public function test_client_sees_proposal_comparison_table_and_can_shortlist(): void
    {
        $client = User::factory()->create(['username' => 'client_cmp', 'role' => 'client']);
        $otherClient = User::factory()->create(['username' => 'other_cmp', 'role' => 'client']);
        $freelancer = User::factory()->create(['username' => 'fl_cmp', 'role' => 'freelancer', 'karma_score' => 30]);

        $job = Job::create([
            'client_id' => $client->id,
            'title' => 'Comparison Job',
            'slug' => 'comparison-job',
            'description' => 'Compare proposals',
            'budget_type' => 'fixed',
            'budget_min' => 1000000,
            'budget_max' => 2000000,
            'status' => 'open',
        ]);

        $proposal = Proposal::create([
            'job_id' => $job->id,
            'freelancer_id' => $freelancer->id,
            'cover_letter' => 'Siap mengerjakan dalam 4 hari.',
            'bid_amount' => 1400000,
            'estimated_days' => 4,
            'status' => 'submitted',
        ]);

        $this->actingAs($client)
            ->get('/jobs/' . $job->slug)
            ->assertOk()
            ->assertSee('Perbandingan Proposal (1)')
            ->assertSee('u/fl_cmp')
            ->assertSee('1.400.000');

        $this->actingAs($otherClient)
            ->patch('/proposals/' . $proposal->id . '/status', ['status' => 'shortlisted'])
            ->assertForbidden();

        $this->actingAs($client)
            ->patch('/proposals/' . $proposal->id . '/status', ['status' => 'shortlisted'])
            ->assertRedirect();

        $this->assertSame('shortlisted', $proposal->fresh()->status);
    }
}
