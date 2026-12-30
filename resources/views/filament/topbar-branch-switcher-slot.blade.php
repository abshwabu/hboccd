@php
    $user = auth()->user();
    $branchContext = app(\App\Modules\Core\Services\BranchContext::class);
    $isConsolidated = $branchContext->isConsolidated();
    $currentBranch = $branchContext->currentBranch();
    $canSwitch = $user instanceof \App\Models\User && $user->canSwitchBranches();
    $branches = $canSwitch
        ? \App\Modules\Core\Models\Branch::query()->active()->orderBy('name')->get()
        : collect();

    $primaryRole = null;
    $loginTimeLabel = null;
    if ($user instanceof \App\Models\User) {
        $branchId = $currentBranch?->id;
        $roleId = \Illuminate\Support\Facades\DB::table('role_assignments')
            ->where('user_id', $user->id)
            ->when($branchId !== null, static fn ($q) => $q->where(static function ($sub) use ($branchId): void {
                $sub->whereNull('branch_id')->orWhere('branch_id', $branchId);
            }))
            ->value('role_id');
        if ($roleId !== null) {
            $primaryRole = \Illuminate\Support\Facades\DB::table('roles')->where('id', $roleId)->value('name');
        }
        if ($user->last_login_at !== null) {
            $loginTimeLabel = $user->last_login_at->setTimezone('Africa/Addis_Ababa')->format('H:i');
        }
    }
@endphp

<div
    data-slot="branch-switcher"
    class="flex items-center gap-x-2.5 text-sm text-gray-600 dark:text-gray-300"
    aria-label="Active branch and user"
>
    {{-- Instant Notification Refresh Button --}}
    <button
        type="button"
        x-data="{ spinning: false }"
        x-on:click="spinning = true; window.Livewire?.dispatch('databaseNotificationsSent'); setTimeout(() => spinning = false, 700)"
        title="Refresh notifications now"
        aria-label="Refresh notifications"
        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-gray-200 bg-white text-gray-600 transition hover:border-primary-500 hover:text-primary-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:text-primary-400"
    >
        <x-filament::icon
            icon="heroicon-o-arrow-path"
            class="h-4 w-4"
            x-bind:class="{ 'animate-spin': spinning }"
        />
    </button>

    {{-- Branch Switcher --}}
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

    {{-- Always-visible Logged-in User Name, Role & Login Time beside Profile Avatar --}}
    @if ($user instanceof \App\Models\User)
        <a
            href="{{ \App\Modules\Core\Filament\Pages\Auth\EditProfile::getUrl() }}"
            title="Profile & Change Password"
            class="hidden sm:flex flex-col items-end leading-tight pl-2 border-l border-gray-200 dark:border-gray-700 hover:opacity-80 transition"
            style="text-decoration: none;"
        >
            <span class="text-xs font-bold text-gray-900 dark:text-gray-100 whitespace-nowrap">
                {{ $user->name }}
            </span>
            <span class="text-[11px] text-gray-500 dark:text-gray-400 whitespace-nowrap">
                {{ $primaryRole ?? 'Staff' }}@if ($loginTimeLabel) · In {{ $loginTimeLabel }}@endif
            </span>
        </a>
    @endif
</div>
