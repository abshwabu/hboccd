<?php

namespace App\Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Core\Services\BranchContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class BranchSwitchController extends Controller
{
    public function __construct(private readonly BranchContext $branchContext) {}

    public function switch(Request $request): RedirectResponse
    {
        /** @var array{branch_id: string} $validated */
        $validated = $request->validate([
            'branch_id' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();

        if ($validated['branch_id'] === 'consolidated') {
            $this->branchContext->switchToConsolidated($user);
        } else {
            $this->branchContext->switchToBranch($user, (int) $validated['branch_id']);
        }

        return back();
    }
}
