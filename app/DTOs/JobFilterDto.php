<?php

namespace App\DTOs;

use Illuminate\Http\Request;

readonly class JobFilterDto
{
    public function __construct(
        public string $search = '',
        public string $tag = '',
        public string $budgetType = '',
        public ?int $budgetMin = null,
        public ?int $budgetMax = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $search = $request->string('q')->toString()
            |> trim(...)
            |> (fn (string $v): string => mb_substr($v, 0, 100));

        $tag = $request->string('tag')->toString() |> trim(...);
        $budgetType = $request->string('budget_type')->toString() |> trim(...);

        $budgetMin = $request->filled('budget_min') ? max(0, $request->integer('budget_min')) : null;
        $budgetMax = $request->filled('budget_max') ? max(0, $request->integer('budget_max')) : null;

        return new self(
            search: $search,
            tag: $tag,
            budgetType: in_array($budgetType, ['fixed', 'hourly'], true) ? $budgetType : '',
            budgetMin: $budgetMin,
            budgetMax: $budgetMax,
        );
    }

    public function withTag(string $tag): self
    {
        return clone($this, ['tag' => $tag]);
    }
}
