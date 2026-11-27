<?php

namespace Database\Seeders;

use App\Models\Job;
use App\Models\Proposal;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $client1 = User::create([
            'name' => 'Budi Santoso',
            'username' => 'budi_client',
            'email' => 'client1@kerjabebas.test',
            'password' => Hash::make('password'),
            'role' => 'client',
            'karma_score' => 12,
            'daily_quota_remaining' => 5,
            'bio' => 'Founder of a small SaaS in Jakarta looking for reliable backend & systems engineers.',
            'portfolio_links' => ['website' => 'https://example.com'],
            'email_verified_at' => now(),
        ]);

        $client2 = User::create([
            'name' => 'Siti Rahayu',
            'username' => 'siti_studio',
            'email' => 'client2@kerjabebas.test',
            'password' => Hash::make('password'),
            'role' => 'client',
            'karma_score' => 8,
            'daily_quota_remaining' => 5,
            'bio' => 'Product manager hiring freelancers for web tools, scrapers, and internal dashboards.',
            'portfolio_links' => ['linkedin' => 'https://linkedin.com/in/siti-studio'],
            'email_verified_at' => now(),
        ]);

        $freelancer1 = User::create([
            'name' => 'Andi Pratama',
            'username' => 'andi_dev',
            'email' => 'freelancer1@kerjabebas.test',
            'password' => Hash::make('password'),
            'role' => 'freelancer',
            'karma_score' => 25,
            'daily_quota_remaining' => 5,
            'bio' => 'Full-stack Laravel & PostgreSQL developer. 6 years experience building fast SSR web apps.',
            'portfolio_links' => [
                'github' => 'https://github.com/andi-dev',
                'website' => 'https://andi.dev',
            ],
            'email_verified_at' => now(),
        ]);

        $freelancer2 = User::create([
            'name' => 'Dewi Lestari',
            'username' => 'dewi_sys',
            'email' => 'freelancer2@kerjabebas.test',
            'password' => Hash::make('password'),
            'role' => 'freelancer',
            'karma_score' => 15,
            'daily_quota_remaining' => 5,
            'bio' => 'Backend engineer, Python/PHP automation, Linux server administration, and API integration.',
            'portfolio_links' => [
                'github' => 'https://github.com/dewi-sys',
                'linkedin' => 'https://linkedin.com/in/dewi-sys',
            ],
            'email_verified_at' => now(),
        ]);

        $tagNames = ['PHP', 'Laravel', 'PostgreSQL', 'Python', 'HTML/CSS', 'HTMX', 'Linux', 'API'];
        $tags = collect($tagNames)->mapWithKeys(function (string $name) {
            $tag = Tag::create([
                'name' => $name,
                'slug' => Str::slug($name),
            ]);

            return [$name => $tag->id];
        });

        $jobsData = [
            [
                'client_id' => $client1->id,
                'title' => 'Build Internal Inventory & Invoice Tracker in Laravel',
                'description' => "Need a fast, table-based internal inventory and invoice tracker.\n\nRequirements:\n- Laravel 12/13 + Blade SSR\n- CSV export & print-friendly invoice\n- Clean PostgreSQL schema",
                'budget_type' => 'fixed',
                'budget_min' => 3500000,
                'budget_max' => 5000000,
                'status' => 'open',
                'tags' => ['PHP', 'Laravel', 'PostgreSQL'],
            ],
            [
                'client_id' => $client1->id,
                'title' => 'Optimize Slow PostgreSQL Queries on Reporting Dashboard',
                'description' => "Our reporting endpoint takes 8 seconds on 2M rows.\n\nScope:\n- Analyze EXPLAIN ANALYZE\n- Add composite/partial indexes\n- Refactor Eloquent queries",
                'budget_type' => 'hourly',
                'budget_min' => 150000,
                'budget_max' => 250000,
                'status' => 'open',
                'tags' => ['PostgreSQL', 'Laravel'],
            ],
            [
                'client_id' => $client2->id,
                'title' => 'Migrate Legacy jQuery Admin Table to HTMX + Blade Partials',
                'description' => "Replace legacy jQuery DataTables with lightweight HTMX partial rendering.\n\nNo heavy JS frameworks. Must load under 300ms.",
                'budget_type' => 'fixed',
                'budget_min' => 2000000,
                'budget_max' => 3000000,
                'status' => 'open',
                'tags' => ['HTML/CSS', 'HTMX', 'Laravel'],
            ],
            [
                'client_id' => $client2->id,
                'title' => 'Python CLI Scraper for Public Government Tender Data',
                'description' => "Build a reliable Python CLI script to fetch, parse, and store daily public tender listings into JSON/CSV.",
                'budget_type' => 'fixed',
                'budget_min' => 1500000,
                'budget_max' => 2500000,
                'status' => 'open',
                'tags' => ['Python', 'Linux'],
            ],
            [
                'client_id' => $client1->id,
                'title' => 'Integrate Xendit/QRIS Webhook Verification Service',
                'description' => "Need a clean PHP service class with unit tests to verify incoming payment webhooks and log audit trails.",
                'budget_type' => 'hourly',
                'budget_min' => 125000,
                'budget_max' => 200000,
                'status' => 'open',
                'tags' => ['PHP', 'API', 'Laravel'],
            ],
        ];

        $jobs = [];
        foreach ($jobsData as $index => $data) {
            $jobTagNames = $data['tags'];
            unset($data['tags']);

            $data['slug'] = Str::slug($data['title']) . '-' . ($index + 1);
            $job = Job::create($data);
            $job->tags()->sync(array_map(fn (string $name) => $tags[$name], $jobTagNames));
            $jobs[] = $job;
        }

        Proposal::create([
            'job_id' => $jobs[0]->id,
            'freelancer_id' => $freelancer1->id,
            'cover_letter' => 'I have built 4 similar Laravel + Blade inventory systems with @media print invoices. Can deliver MVP in 7 days.',
            'bid_amount' => 4200000,
            'estimated_days' => 7,
            'status' => 'submitted',
        ]);

        Proposal::create([
            'job_id' => $jobs[0]->id,
            'freelancer_id' => $freelancer2->id,
            'cover_letter' => 'Experienced in PostgreSQL schema design and Laravel backend APIs. Happy to build this with clean migrations and tests.',
            'bid_amount' => 4500000,
            'estimated_days' => 10,
            'status' => 'shortlisted',
        ]);

        Proposal::create([
            'job_id' => $jobs[1]->id,
            'freelancer_id' => $freelancer1->id,
            'cover_letter' => 'I can profile your slow queries using EXPLAIN ANALYZE and add proper covering indexes.',
            'bid_amount' => 200000,
            'estimated_days' => 3,
            'status' => 'submitted',
        ]);

        Proposal::create([
            'job_id' => $jobs[3]->id,
            'freelancer_id' => $freelancer2->id,
            'cover_letter' => 'Built multiple Python CLI scrapers with retry/backoff and cron scheduling on Ubuntu.',
            'bid_amount' => 1800000,
            'estimated_days' => 5,
            'status' => 'submitted',
        ]);
    }
}
