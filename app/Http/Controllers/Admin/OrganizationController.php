<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\AdministratorInvitation;
use App\Notifications\OrganizationAccessGranted;
use App\Support\OrganizationSettings;
use App\Support\Audit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Super-admin only: create and manage all organizations.
 * Org-admins (organization_id !== null) are blocked at the controller level.
 */
class OrganizationController extends Controller
{
    public function show(Organization $organization): View
    {
        $this->requireSuperAdmin();
        $organization->load(['parentOrganization', 'childOrganizations' => fn ($query) => $query->withCount('volunteerEntries')->orderBy('name')])
            ->loadCount(['locations', 'volunteerEntries', 'specialEvents']);
        $administrators = $organization->users()->wherePivot('role', 'admin')->orderBy('name')->get();
        $excludedParentIds = $organization->descendants()->modelKeys();
        $excludedParentIds[] = $organization->id;
        $parentOptions = Organization::whereNotIn('id', $excludedParentIds)->orderBy('name')->get();

        return view('admin.organizations.show', compact('organization', 'administrators', 'parentOptions'));
    }

    public function updateHierarchy(Request $request, Organization $organization): RedirectResponse
    {
        $this->requireSuperAdmin();
        $data = $request->validate([
            'parent_organization_id' => ['nullable', 'integer', Rule::exists('organizations', 'id')->whereNull('deleted_at')],
            'allow_parent_reporting' => 'nullable|boolean',
        ]);
        $parentId = filled($data['parent_organization_id'] ?? null) ? (int) $data['parent_organization_id'] : null;

        if ($parentId !== null) {
            $cursor = Organization::findOrFail($parentId);
            $visited = [];
            while ($cursor) {
                if ($cursor->id === $organization->id || isset($visited[$cursor->id])) {
                    throw ValidationException::withMessages([
                        'parent_organization_id' => 'This parent would create a circular organization hierarchy.',
                    ]);
                }
                $visited[$cursor->id] = true;
                $cursor = $cursor->parent_organization_id
                    ? Organization::find($cursor->parent_organization_id)
                    : null;
            }
        }

        $organization->parent_organization_id = $parentId;
        $organization->allow_parent_reporting = $parentId !== null && (bool) ($data['allow_parent_reporting'] ?? false);
        $organization->save();

        return redirect()->route('admin.organizations.show', $organization)
            ->with('success', 'Organization hierarchy updated.');
    }

    public function updateChildReporting(Request $request, Organization $organization, Organization $child): RedirectResponse
    {
        $this->requireSuperAdmin();
        abort_unless($child->parent_organization_id === $organization->id, 404);
        $data = $request->validate(['allow_parent_reporting' => ['required', 'boolean']]);
        $child->update(['allow_parent_reporting' => (bool) $data['allow_parent_reporting']]);

        return redirect()->route('admin.organizations.show', $organization)
            ->with('success', 'Parent-level reporting access updated.');
    }

    public function inviteAdministrator(Request $request, Organization $organization): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor->isPlatformWorkspace() || $actor->adminOrganizationId() === $organization->id, 403);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
        ]);
        $user = User::withTrashed()->where('email', $validated['email'])->first();

        if ($user?->trashed()) {
            return back()->withErrors(['email' => 'This account is unavailable.'])->withInput();
        }
        if ($user && ! $actor->isSuperAdmin() && $user->hasOrganizationRole($organization->id, 'admin')) {
            return back()->withErrors(['email' => 'Only platform administrators can manage another administrator.'])->withInput();
        }
        $previousRole = $user?->organizations()->where('organizations.id', $organization->id)->first()?->pivot->role;

        $user = DB::transaction(function () use ($user, $validated, $organization, $actor, $previousRole) {
            if (! $user) {
                $user = User::create([...$validated, 'password' => Str::random(64)]);
                $user->organizations()->attach($organization->id, ['role' => 'admin']);
                $status = Password::sendResetLink(
                    ['email' => $user->email],
                    fn ($recipient, $token) => $recipient->notify(new AdministratorInvitation($token, $organization->name))
                );
                if ($status !== Password::RESET_LINK_SENT) {
                    throw ValidationException::withMessages(['email' => __($status)]);
                }
            } else {
                $user->organizations()->syncWithoutDetaching([$organization->id => ['role' => 'admin']]);
                $user->notify(new OrganizationAccessGranted($organization));
            }
            Audit::record('membership.admin_invited', 'membership', 'Invited an organization administrator',
                actorId: $actor->id, organizationId: $organization->id, subjectUserId: $user->id);
            if ($previousRole === null) {
                Audit::record('membership.added', 'membership', 'Added an administrator membership',
                    actorId: $actor->id, organizationId: $organization->id, subjectUserId: $user->id);
            } elseif ($previousRole !== 'admin') {
                Audit::record('membership.role_changed', 'membership', 'Changed membership role to Administrator',
                    actorId: $actor->id, organizationId: $organization->id, subjectUserId: $user->id);
            }
            return $user;
        });

        return redirect()->route($actor->isPlatformWorkspace() ? 'admin.organizations.show' : 'admin.users.index', $actor->isPlatformWorkspace() ? $organization : [])
            ->with('success', "Administrator access assigned. An email was sent to {$user->email}.");
    }

    public function index(Request $request): View
    {
        $this->requireSuperAdmin();

        $validated = $request->validate([
            'search' => 'nullable|string|max:255',
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
        ]);
        $filters = array_filter($validated, fn ($value) => filled($value));
        if ($request->integer('page') > 1) {
            $filters['page'] = $request->integer('page');
        }
        $request->session()->put('platform_organization_filters', $filters);
        $organizations = Organization::with('parentOrganization')
            ->withCount(['childOrganizations', 'locations', 'volunteerEntries', 'users as administrators_count' => fn ($q) => $q->where('organization_user.role', 'admin')])
            ->when(! empty($validated['search']), fn ($q) => $q->where('name', 'like', '%'.trim($validated['search']).'%'))
            ->when(! empty($validated['status']), fn ($q) => $q->where('is_active', $validated['status'] === 'active'))
            ->orderBy('name')
            ->paginate(20)->withQueryString();

        return view('admin.organizations.index', compact('organizations'));
    }

    public function create(): View
    {
        $this->requireSuperAdmin();

        $defaults = OrganizationSettings::defaults();

        return view('admin.organizations.create', compact('defaults'));
    }

    public function store(Request $request): RedirectResponse
    {
        $this->requireSuperAdmin();
        $defaults = OrganizationSettings::defaults();
        $request->mergeIfMissing([
            'accent_color' => '#0d6efd',
            'welcome_title' => $defaults->welcomeTitle,
            'welcome_message' => $defaults->welcomeMessage,
            'submit_button_text' => $defaults->submitButtonText,
            'success_message' => $defaults->successMessage,
            'label_name' => $defaults->labelName,
            'label_location' => $defaults->labelLocation,
            'label_date' => $defaults->labelDate,
            'label_hours' => $defaults->labelHours,
        ]);

        $validated = $request->validate([
            'name'               => 'required|string|max:255',
            'slug'               => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', Rule::notIn(['admin', 'login', 'logout', 'account', 'build', 'storage']), 'unique:organizations,slug'],
            'accent_color'       => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_active'          => 'nullable|boolean',
            'logo'               => 'nullable|image|max:2048|mimes:jpg,jpeg,png,webp',
            'welcome_title'      => 'required|string|max:255',
            'welcome_message'    => 'required|string|max:500',
            'submit_button_text' => 'required|string|max:100',
            'success_message'    => 'required|string|max:500',
            'label_name'         => 'required|string|max:100',
            'label_location'     => 'required|string|max:100',
            'label_date'         => 'required|string|max:100',
            'label_hours'        => 'required|string|max:100',
            'require_name'       => 'nullable|boolean',
            'show_notes'         => 'nullable|boolean',
            'show_hours_hint'    => 'nullable|boolean',
        ]);

        $settings = $this->buildSettings($validated);

        $org = Organization::create([
            'name'         => $validated['name'],
            'slug'         => $validated['slug'],
            'accent_color' => $validated['accent_color'],
            'is_active'    => (bool) ($validated['is_active'] ?? true),
            'settings'     => $settings->toArray(),
        ]);

        if ($request->hasFile('logo')) {
            $org->update([
                'logo_path' => $request->file('logo')->store('logos', 'public'),
            ]);
        }

        return redirect()->route('admin.organizations.show', $org)
            ->with('success', "Organization \"{$org->name}\" created successfully.");
    }

    public function edit(Organization $organization): View
    {
        $this->requireSuperAdmin();

        return view('admin.organizations.edit', compact('organization'));
    }

    public function update(Request $request, Organization $organization): RedirectResponse
    {
        $this->requireSuperAdmin();

        $validated = $request->validate([
            'name'               => 'required|string|max:255',
            'slug'               => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', Rule::notIn(['admin', 'login', 'logout', 'account', 'build', 'storage']), Rule::unique('organizations', 'slug')->ignore($organization->id)],
            'accent_color'       => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'is_active'          => 'nullable|boolean',
            'logo'               => 'nullable|image|max:2048|mimes:jpg,jpeg,png,webp',
            'remove_logo'        => 'nullable|boolean',
            'welcome_title'      => 'required|string|max:255',
            'welcome_message'    => 'required|string|max:500',
            'submit_button_text' => 'required|string|max:100',
            'success_message'    => 'required|string|max:500',
            'label_name'         => 'required|string|max:100',
            'label_location'     => 'required|string|max:100',
            'label_date'         => 'required|string|max:100',
            'label_hours'        => 'required|string|max:100',
            'require_name'       => 'nullable|boolean',
            'show_notes'         => 'nullable|boolean',
            'show_hours_hint'    => 'nullable|boolean',
        ]);

        $settings = $this->buildSettings($validated);

        $update = [
            'name'         => $validated['name'],
            'slug'         => $validated['slug'],
            'accent_color' => $validated['accent_color'],
            'is_active'    => (bool) ($validated['is_active'] ?? false),
            'settings'     => $settings->toArray(),
        ];

        if ($request->boolean('remove_logo') && $organization->logo_path) {
            Storage::disk('public')->delete($organization->logo_path);
            $update['logo_path'] = null;
        }

        if ($request->hasFile('logo')) {
            if ($organization->logo_path) {
                Storage::disk('public')->delete($organization->logo_path);
            }
            $update['logo_path'] = $request->file('logo')->store('logos', 'public');
        }

        $organization->update($update);

        return redirect()->route('admin.organizations.show', $organization)
            ->with('success', "Organization \"{$organization->name}\" updated successfully.");
    }

    public function destroy(Organization $organization): RedirectResponse
    {
        $this->requireSuperAdmin();

        $name = $organization->name;
        $organization->delete();

        return redirect()->route('admin.organizations.index')
            ->with('success', "\"{$name}\" has been archived. Recorded hours and organization data are preserved.");
    }

    public function toggleActive(Organization $organization): RedirectResponse
    {
        $this->requireSuperAdmin();

        $organization->update(['is_active' => ! $organization->is_active]);

        $status = $organization->is_active ? 'activated' : 'deactivated';

        return back()->with('success', "\"{$organization->name}\" has been {$status}.");
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private function requireSuperAdmin(): void
    {
        if (! auth()->user()?->isPlatformWorkspace()) {
            abort(403, 'Only super-admins can manage organizations.');
        }
    }

    private function buildSettings(array $validated): OrganizationSettings
    {
        return OrganizationSettings::fromArray([
            'welcome_title'      => $validated['welcome_title'],
            'welcome_message'    => $validated['welcome_message'],
            'submit_button_text' => $validated['submit_button_text'],
            'success_message'    => $validated['success_message'],
            'labels' => [
                'name'     => $validated['label_name'],
                'location' => $validated['label_location'],
                'date'     => $validated['label_date'],
                'hours'    => $validated['label_hours'],
            ],
            'form' => [
                'require_name'    => (bool) ($validated['require_name']    ?? false),
                'show_notes'      => (bool) ($validated['show_notes']      ?? false),
                'show_hours_hint' => (bool) ($validated['show_hours_hint'] ?? true),
            ],
        ]);
    }
}
