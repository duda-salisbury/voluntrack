@extends('layouts.admin')
@section('title', $organization->name)
@section('content')
<div class="container-fluid workspace">
    <div class="page-heading">
        <div>
            <p class="eyebrow">Organization overview</p>
            <h1>{{ $organization->name }}</h1>
            <p class="text-muted mb-0">A home for your community's contribution.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <form method="POST" action="{{ route('account.organizations.workspace', $organization) }}">@csrf<button class="btn btn-primary">Open Workspace</button></form>
            <a href="{{ route('admin.organizations.edit', $organization) }}" class="btn btn-outline-secondary">Settings &amp; branding</a>
            <form method="POST" action="{{ route('admin.organizations.toggle-active', $organization) }}">@csrf @method('PATCH')<button class="btn btn-outline-secondary" type="submit" onclick="return confirm('{{ $organization->is_active ? 'Deactivate' : 'Activate' }} this organization?')">{{ $organization->is_active ? 'Deactivate' : 'Activate' }}</button></form>
            <form method="POST" action="{{ route('admin.organizations.destroy', $organization) }}">@csrf @method('DELETE')<button class="btn btn-outline-danger" type="submit" onclick="return confirm('Archive this organization? Its public form and admin workspace will be unavailable. Recorded hours are preserved.')">Archive</button></form>
        </div>
    </div>
    @unless($organization->is_active)
        <div class="alert alert-warning">This organization is inactive. Its public form and administrator access are unavailable until you activate it in settings.</div>
    @endunless
    <section class="card mb-4" aria-labelledby="hierarchy-title">
        <div class="card-body">
            <p class="eyebrow">Organization structure</p>
            <h2 class="h4" id="hierarchy-title">Parent organization &amp; chapters</h2>
            <p class="small text-muted">Affiliation does not share administrators or operational records. Parent administrators can only view this organization's reports when access is explicitly enabled.</p>
            @if($organization->parentOrganization)
                <p class="mb-3">Parent organization: <a class="fw-semibold" href="{{ route('admin.organizations.show', $organization->parentOrganization) }}">{{ $organization->parentOrganization->name }}</a></p>
            @else
                <p class="mb-3 text-muted">No parent organization assigned.</p>
            @endif
            <form method="POST" action="{{ route('admin.organizations.hierarchy.update', $organization) }}" class="row g-3 align-items-end">
                @csrf
                @method('PUT')
                <div class="col-md-6">
                    <label class="form-label" for="parent-organization">Parent organization</label>
                    <select class="form-select" name="parent_organization_id" id="parent-organization">
                        <option value="">None — standalone organization</option>
                        @foreach($parentOptions as $parent)
                            <option value="{{ $parent->id }}" @selected(old('parent_organization_id', $organization->parent_organization_id) == $parent->id)>{{ $parent->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <input type="hidden" name="allow_parent_reporting" value="0">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="allow_parent_reporting" id="allow-parent-reporting" value="1" @checked(old('allow_parent_reporting', $organization->allow_parent_reporting))>
                        <label class="form-check-label" for="allow-parent-reporting">Allow parent administrators to view consolidated reports</label>
                    </div>
                </div>
                <div class="col-md-2"><button class="btn btn-primary w-100">Save hierarchy</button></div>
                @error('parent_organization_id')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
            </form>
            @if($organization->childOrganizations->isNotEmpty())
                <hr>
                <h3 class="h5">Chapters / organizations</h3>
                <div class="table-responsive"><table class="table align-middle mb-0">
                    <thead><tr><th scope="col">Organization</th><th scope="col">Submissions</th><th scope="col">Consolidated reports</th><th scope="col"><span class="visually-hidden">Action</span></th></tr></thead>
                    <tbody>
                    @foreach($organization->childOrganizations as $child)
                        <tr>
                            <th scope="row" class="fw-normal"><a href="{{ route('admin.organizations.show', $child) }}">{{ $child->name }}</a></th>
                            <td>{{ number_format($child->volunteer_entries_count) }}</td>
                            <td>{{ $child->allow_parent_reporting ? 'Allowed' : 'Not allowed' }}</td>
                            <td><form method="POST" action="{{ route('admin.organizations.children.reporting', [$organization, $child]) }}" class="d-flex flex-wrap gap-2 align-items-center">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="allow_parent_reporting" value="0">
                                <div class="form-check"><input class="form-check-input" type="checkbox" name="allow_parent_reporting" id="reporting-{{ $child->id }}" value="1" @checked($child->allow_parent_reporting)><label class="form-check-label small" for="reporting-{{ $child->id }}">Allow reports</label></div>
                                <button class="btn btn-sm btn-outline-primary">Save</button>
                            </form></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            @endif
        </div>
    </section>
    <section class="share-panel mb-4" aria-labelledby="share-title">
        <div><p class="eyebrow">Ready to share</p><h2 id="share-title" class="h5">Your volunteer logging link</h2><p class="small text-muted">No account required. Share in a newsletter, on your website, or with your crew.</p></div>
        <label for="public-url" class="visually-hidden">Public logging URL</label>
        <div class="d-flex flex-wrap gap-2">
            <input id="public-url" class="form-control share-url" readonly value="{{ route('org.hours.index', $organization) }}">
            <button class="btn btn-primary" type="button" data-copy-target="public-url">Copy link</button>
            <a href="{{ route('org.hours.index', $organization) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary">Preview form</a>
        </div>
        <p class="small mt-2 mb-0" data-copy-status role="status"></p>
    </section>
    <div class="row g-4">
        <section class="col-lg-5">
            <div class="card h-100"><div class="card-body">
                <p class="eyebrow">Make it yours</p><h2 class="h4">Your next steps</h2>
                <ol class="onboarding-list">
                    <li><a href="#administrators">Invite an administrator</a><span>They choose their own password through a secure email link.</span></li>
                    <li><a href="{{ route('admin.locations.index', ['org' => $organization->id]) }}">Set up locations</a><span>{{ $organization->locations_count }} locations ready for volunteer work.</span></li>
                    <li><a href="{{ route('admin.organizations.edit', $organization) }}">Personalize the public form</a><span>Logo, color, welcome message, and field labels.</span></li>
                    <li><a href="{{ route('admin.special-events.index', ['organization_id' => $organization->id]) }}">Plan a special event</a><span>Optional events bring related contributions together.</span></li>
                    <li><a href="{{ route('admin.reports', ['organization_id' => $organization->id]) }}">See your impact</a><span>{{ $organization->volunteer_entries_count }} submissions recorded.</span></li>
                </ol>
            </div></div>
        </section>
        <section class="col-lg-7" id="administrators">
            <div class="card"><div class="card-body">
                <p class="eyebrow">Organization access</p><h2 class="h4">Administrators</h2>
                @forelse($administrators as $administrator)
                    <div class="border-bottom py-3 d-flex justify-content-between gap-2 flex-wrap">
                        <div><strong>{{ $administrator->name }}</strong><div class="small text-muted">{{ $administrator->email }}</div></div>
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('admin.users.index', ['search' => $administrator->email]) }}">Manage access</a>
                    </div>
                @empty
                    <p class="text-muted">Invite the first administrator to welcome {{ $organization->name }} to Voluntrack.</p>
                @endforelse
                <h3 class="h6 mt-4">Invite or assign an administrator</h3>
                <p class="small text-muted">New accounts receive a password-setup email. Existing accounts keep their credentials and other memberships.</p>
                <form method="POST" action="{{ route('admin.organizations.administrators', $organization) }}" class="row g-3">
                    @csrf
                    <div class="col-sm-6"><label class="form-label" for="invite-name">Name</label><input id="invite-name" class="form-control @error('name') is-invalid @enderror" name="name" value="{{ old('name') }}" required maxlength="255" autocomplete="name">@error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-sm-6"><label class="form-label" for="invite-email">Email</label><input id="invite-email" type="email" class="form-control @error('email') is-invalid @enderror" name="email" value="{{ old('email') }}" required autocomplete="email">@error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-12"><button class="btn btn-primary">Send secure invitation</button></div>
                </form>
            </div></div>
        </section>
    </div>
</div>
@endsection
