<?php

namespace App\Http\Controllers;

use App\Models\Contract;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(string $username): View
    {
        $user = User::where('username', $username)->firstOrFail();

        $completedContracts = Contract::query()
            ->with(['job', 'client', 'freelancer'])
            ->where('status', 'completed')
            ->where(function ($query) use ($user): void {
                $query->where('client_id', $user->id)
                    ->orWhere('freelancer_id', $user->id);
            })
            ->latest('completed_at')
            ->get();

        return view('profile.show', [
            'user' => $user,
            'completedContracts' => $completedContracts,
        ]);
    }

    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'bio' => ['nullable', 'string', 'max:2000'],
            'portfolio_links' => ['nullable', 'array'],
            'portfolio_links.github' => ['nullable', 'url', 'max:255'],
            'portfolio_links.linkedin' => ['nullable', 'url', 'max:255'],
            'portfolio_links.website' => ['nullable', 'url', 'max:255'],
        ]);

        $portfolioLinks = array_filter(
            $validated['portfolio_links'] ?? [],
            fn (?string $url): bool => filled($url),
        );

        $user = $request->user();
        $user->update([
            'name' => $validated['name'],
            'bio' => $validated['bio'] ?? null,
            'portfolio_links' => $portfolioLinks ?: null,
        ]);

        return redirect()->route('profile.show', $user->username)
            ->with('status', 'Profil berhasil diperbarui.');
    }
}
