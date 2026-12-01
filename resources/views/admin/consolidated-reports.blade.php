@extends('layouts.admin')
@section('title', 'Consolidated reports')
@section('content')
<div class="container-fluid workspace">
    <div class="page-heading">
        <div><p class="eyebrow">{{ $organization->name }} / Reporting</p><h1>Consolidated reporting</h1><p class="text-muted mb-0">Volunteer activity for this organization and chapters that have explicitly allowed parent reporting.</p></div>
        <a class="btn btn-outline-secondary" href="{{ route('admin.reports') }}">Organization reports</a>
    </div>
    <form method="GET" action="{{ route('admin.reports.consolidated') }}" class="card mb-4">
        <div class="card-body"><div class="row g-3 align-items-end">
            <div class="col-sm-5"><label class="form-label" for="date-from">From</label><input class="form-control" type="date" id="date-from" name="date_from" value="{{ $data['date_from'] ?? '' }}"></div>
            <div class="col-sm-5"><label class="form-label" for="date-to">Through</label><input class="form-control" type="date" id="date-to" name="date_to" value="{{ $data['date_to'] ?? '' }}"></div>
            <div class="col-sm-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1">Filter</button></div>
        </div></div>
    </form>
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3"><div class="card metric-card h-100"><div class="card-body"><span class="text-muted small">Total volunteer-hours</span><div class="fs-2 fw-bold">{{ number_format($summary['total_hours'], 1) }}</div></div></div></div>
        <div class="col-sm-6 col-xl-3"><div class="card metric-card h-100"><div class="card-body"><span class="text-muted small">Submissions</span><div class="fs-2 fw-bold">{{ number_format($summary['submissions']) }}</div></div></div></div>
        <div class="col-sm-6 col-xl-3"><div class="card metric-card h-100"><div class="card-body"><span class="text-muted small">Individual hours</span><div class="fs-2 fw-bold">{{ number_format($summary['individual_hours'], 1) }}</div></div></div></div>
        <div class="col-sm-6 col-xl-3"><div class="card metric-card h-100"><div class="card-body"><span class="text-muted small">Group-total hours</span><div class="fs-2 fw-bold">{{ number_format($summary['group_hours'], 1) }}</div></div></div></div>
    </div>
    <div class="alert alert-info">These totals include each original contribution once. Reported participations are not unique volunteers; unique volunteer counts are not combined across organizations.</div>
    <section class="card"><div class="table-responsive"><table class="table align-middle mb-0">
        <caption class="visually-hidden">Volunteer totals by organization in the authorized hierarchy</caption>
        <thead><tr><th scope="col">Organization</th><th scope="col" class="text-end">Submissions</th><th scope="col" class="text-end">Individual hours</th><th scope="col" class="text-end">Group-total hours</th><th scope="col" class="text-end">Total hours</th><th scope="col" class="text-end">Reported participations</th></tr></thead>
        <tbody>
        @foreach($breakdown as $row)
            <tr>
                <th scope="row" class="fw-semibold">{{ $row['organization']->name }}@if($row['organization']->id === $organization->id) <span class="badge bg-secondary-subtle text-secondary">This organization</span>@endif</th>
                <td class="text-end">{{ number_format($row['submissions']) }}</td>
                <td class="text-end">{{ number_format($row['individual_hours'], 1) }}</td>
                <td class="text-end">{{ number_format($row['group_hours'], 1) }}</td>
                <td class="text-end fw-semibold">{{ number_format($row['total_hours'], 1) }}</td>
                <td class="text-end">{{ number_format($row['reported_participations']) }}</td>
            </tr>
        @endforeach
        </tbody>
        <tfoot><tr class="fw-bold"><th scope="row">Total</th><td class="text-end">{{ number_format($summary['submissions']) }}</td><td class="text-end">{{ number_format($summary['individual_hours'], 1) }}</td><td class="text-end">{{ number_format($summary['group_hours'], 1) }}</td><td class="text-end">{{ number_format($summary['total_hours'], 1) }}</td><td class="text-end">{{ number_format($summary['reported_participations']) }}</td></tr></tfoot>
    </table></div></section>
</div>
@endsection
