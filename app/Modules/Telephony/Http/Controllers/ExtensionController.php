<?php

namespace App\Modules\Telephony\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Provisioning\Compiler\NumberCompiler;
use App\Modules\Provisioning\LatestOperations;
use App\Modules\Provisioning\ProvisioningHealth;
use App\Modules\Softphone\Models\UserExtension;
use App\Modules\Telephony\Actions\ManageExtensions;
use App\Modules\Telephony\Enums\ExtensionStatus;
use App\Modules\Telephony\ExtensionRegistrations;
use App\Modules\Telephony\Http\Requests\StoreExtensionRequest;
use App\Modules\Telephony\Http\Requests\UpdateExtensionRequest;
use App\Modules\Telephony\Models\CallingProfile;
use App\Modules\Telephony\Models\Extension;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ExtensionController extends Controller
{
    public function index(
        Request $request,
        Tenant $tenant,
        ManageExtensions $extensions,
        ProvisioningHealth $health,
        LatestOperations $latest,
        ExtensionRegistrations $registrations,
    ): Response {
        $assignment = $tenant->pbxAssignment()->with(['node'])->first();
        $list = Extension::query()->orderBy('extension_number')->get();
        $operations = $latest->of($tenant->id, Extension::MORPH, $list->modelKeys());
        $users = UserExtension::query()->pluck('user_id', 'extension_id');

        return Inertia::render('tenants/extensions/Index', [
            'assignment' => $assignment === null ? null : [
                'node' => $assignment->node->name,
                'code' => $tenant->code,
                'status' => $assignment->status->value,
                'voicemail' => $assignment->node->hasVoicemail(),
                'server' => $assignment->node->sipServer($tenant),
            ],
            'extensions' => $list->map(fn (Extension $extension): array => [
                'id' => $extension->id,
                'extension_number' => $extension->extension_number,
                'display_name' => $extension->display_name,
                'status' => $extension->status->value,
                'voicemail_enabled' => $extension->voicemail_enabled,
                'calling_profile_id' => $extension->calling_profile_id,
                'user_id' => $users->get($extension->id),
                'version' => $extension->version,
                'provisioning' => $operations->get($extension->id),
            ]),
            // who may use an extension (and get its SIP account in the softphone app)
            'members' => TenantMembership::query()->with('user:id,name')->get()
                ->map(fn (TenantMembership $membership): array => ['id' => $membership->user_id, 'name' => $membership->user->name])
                ->sortBy('name')
                ->values(),
            'callingProfiles' => CallingProfile::query()->orderBy('name')->get(['id', 'name', 'is_default'])->map(fn (CallingProfile $profile): array => $profile->only('id', 'name', 'is_default')),
            // read live from the node after the page shows, so a slow or unreachable node never holds it up
            'registrations' => Inertia::defer(fn (): array => $registrations->of($list)),
            'nextNumber' => $extensions->nextFreeNumber(),
            'statuses' => ExtensionStatus::options(),
            'canManage' => $request->user()->can('manageExtensions', $tenant),
            'provisioningStalled' => $health->stalledFor($tenant->id),
        ]);
    }

    public function store(StoreExtensionRequest $request, Tenant $tenant, ManageExtensions $extensions): RedirectResponse
    {
        $created = $extensions->create($request->string('extension_number')->toString(), $request->string('display_name')->toString());

        $this->revealCredential($created['extension'], $created['password']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Extension {$created['extension']->extension_number} created. It is being written to the PBX."]);

        return back();
    }

    public function update(UpdateExtensionRequest $request, Tenant $tenant, int $extension, ManageExtensions $extensions): RedirectResponse
    {
        $extensions->update(
            Extension::query()->findOrFail($extension),
            $request->string('display_name')->toString(),
            $request->enum('status', ExtensionStatus::class) ?? ExtensionStatus::Active,
            $request->filled('version') ? $request->integer('version') : null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Extension updated.']);

        return back();
    }

    public function destroy(Tenant $tenant, int $extension, ManageExtensions $extensions): RedirectResponse
    {
        Gate::authorize('manageExtensions', $tenant);

        $extensions->delete(Extension::query()->findOrFail($extension));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Extension deleted.']);

        return back();
    }

    public function rotateCredential(Tenant $tenant, int $extension, ManageExtensions $extensions): RedirectResponse
    {
        Gate::authorize('manageExtensions', $tenant);

        $model = Extension::query()->findOrFail($extension);
        $rotated = $extensions->rotateCredential($model);

        $this->revealCredential($model, $rotated['password']);
        Inertia::flash('toast', ['type' => 'success', 'message' => "New SIP password for {$model->extension_number}. The old one stops working once the PBX has it."]);

        return back();
    }

    public function voicemail(Request $request, Tenant $tenant, int $extension, ManageExtensions $extensions): RedirectResponse
    {
        Gate::authorize('manageExtensions', $tenant);
        $request->validate(['enabled' => ['required', 'boolean']]);

        $model = Extension::query()->findOrFail($extension);
        $result = $extensions->setVoicemail($model, $request->boolean('enabled'));

        if ($result['pin'] !== null) {
            $this->revealVoicemailPin($model, $result['pin']);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $result['pin'] === null
            ? "Voicemail of {$model->extension_number} turned off."
            : "Voicemail of {$model->extension_number} turned on."]);

        return back();
    }

    public function resetVoicemailPin(Tenant $tenant, int $extension, ManageExtensions $extensions): RedirectResponse
    {
        Gate::authorize('manageExtensions', $tenant);

        $model = Extension::query()->findOrFail($extension);
        $this->revealVoicemailPin($model, $extensions->resetVoicemailPin($model)['pin']);

        Inertia::flash('toast', ['type' => 'success', 'message' => "New voicemail PIN for {$model->extension_number}."]);

        return back();
    }

    public function callingProfile(Request $request, Tenant $tenant, int $extension, ManageExtensions $extensions): RedirectResponse
    {
        Gate::authorize('manageExtensions', $tenant);
        $request->validate([
            'calling_profile_id' => ['present', 'nullable', 'integer'],
            'version' => ['nullable', 'integer', 'min:1'],
        ]);

        $model = Extension::query()->findOrFail($extension);
        $extensions->setCallingProfile(
            $model,
            $request->filled('calling_profile_id') ? $request->integer('calling_profile_id') : null,
            $request->filled('version') ? $request->integer('version') : null,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Calling profile of {$model->extension_number} changed. It is being written to the PBX."]);

        return back();
    }

    public function reapply(Tenant $tenant, int $extension, ManageExtensions $extensions): RedirectResponse
    {
        Gate::authorize('manageExtensions', $tenant);

        $extensions->reapply(Extension::query()->findOrFail($extension));

        Inertia::flash('toast', ['type' => 'info', 'message' => 'Writing the extension to the PBX again.']);

        return back();
    }

    /**
     * The password is in this one response only; it is never sent again (v1.1 §12).
     */
    private function revealCredential(Extension $extension, string $password): void
    {
        Inertia::flash('sipCredential', [
            'extension_number' => $extension->extension_number,
            'username' => $extension->extension_number,
            'password' => $password,
            ...$extension->node->sipServer($extension->tenant),
        ]);
    }

    /**
     * The PIN is in this one response only, like a SIP password.
     */
    private function revealVoicemailPin(Extension $extension, string $pin): void
    {
        Inertia::flash('voicemailPin', [
            'extension_number' => $extension->extension_number,
            'pin' => $pin,
            'feature_code' => NumberCompiler::VOICEMAIL_MAIN_EXTEN,
        ]);
    }
}
