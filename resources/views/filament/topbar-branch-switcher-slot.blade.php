@php
    $user = auth()->user();
    $branchContext = app(\App\Modules\Core\Services\BranchContext::class);
    $isConsolidated = $branchContext->isConsolidated();
    $currentBranch = $branchContext->currentBranch();
    $canSwitch = $user instanceof \App\Models\User && $user->canSwitchBranches();
    $branches = $canSwitch
        ? \App\Modules\Core\Models\Branch::query()->active()->orderBy('name')->get()
        : collect();
@endphp

<div
    data-slot="branch-switcher"
    class="flex items-center gap-x-2 text-sm text-gray-600 dark:text-gray-300"
    aria-label="Active branch"
>
    @if ($canSwitch)
        <form method="POST" action="{{ route('core.branch-context.switch') }}" class="flex items-center gap-x-2">
            @csrf
            <label for="topbar-branch-select" class="sr-only">Switch Branch</label>
            <select
                id="topbar-branch-select"
                name="branch_id"
                onchange="this.form.submit()"
                class="rounded-lg border border-gray-300 bg-white px-2.5 py-1 text-xs font-medium text-gray-800 shadow-sm focus:border-primary-500 focus:outline-none dark:border-gray-700 dark:bg-gray-900 dark:text-gray-100"
            >
                @foreach ($branches as $branch)
                    <option value="{{ $branch->id }}" @selected(! $isConsolidated && $currentBranch?->id === $branch->id)>
                        {{ $branch->name }} ({{ $branch->code }})
                    </option>
                @endforeach
                <option value="consolidated" @selected($isConsolidated)>
                    Consolidated (Read-Only)
                </option>
            </select>
        </form>
        @if ($isConsolidated)
            <span class="rounded-md bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                Read-Only
            </span>
        @endif
    @elseif ($currentBranch)
        <span class="rounded-md bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700 dark:bg-gray-800 dark:text-gray-200">
            {{ $currentBranch->name }} ({{ $currentBranch->code }})
        </span>
    @endif
</div>
