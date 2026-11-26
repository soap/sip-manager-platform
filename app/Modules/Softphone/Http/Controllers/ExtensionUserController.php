<?php

namespace App\Modules\Softphone\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Softphone\Actions\AssignExtensionUser;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Who uses an extension, from the Extensions page.
 */
class ExtensionUserController extends Controller
{
    public function update(Request $request, Tenant $tenant, int $extension, AssignExtensionUser $assign): RedirectResponse
    {
        Gate::authorize('manageExtensions', $tenant);
        $request->validate(['user_id' => ['present', 'nullable', 'integer']]);

        $model = Extension::query()->findOrFail($extension);
        $assign->handle($model, $request->filled('user_id') ? $request->integer('user_id') : null);

        Inertia::flash('toast', ['type' => 'success', 'message' => $request->filled('user_id')
            ? "User of {$model->extension_number} changed."
            : "{$model->extension_number} has no user now."]);

        return back();
    }
}
