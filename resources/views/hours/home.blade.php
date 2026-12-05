@extends('layouts.app')

@section('title', $org->name)
@section('body-class', 'org-home-page')

@section('content')
@php
    $eventsByMonth = $upcomingEvents->groupBy(fn ($event) => $event->starts_on->format('F Y'));
@endphp
<div class="container org-home">
    <section class="org-hero" aria-labelledby="org-name">
        <div class="org-hero-copy">
            @if($parent)
                <p class="eyebrow">Part of <a href="{{ route('org.home', $parent) }}">{{ $parent->name }}</a></p>
            @endif
            <h1 id="org-name">{{ $org->name }}</h1>
            <p class="org-hero-lede">{{ $org->config->welcomeMessage }}</p>
        </div>
        <div class="org-hero-actions">
            <a href="{{ route('org.hours.index', $org) }}" class="btn btn-log btn-lg">Log volunteer hours</a>
            @auth
                <a href="{{ route('org.account.history', $org) }}" class="btn btn-outline-secondary">My hours</a>
            @else
                <a href="{{ route('org.account.register', $org) }}" class="btn btn-outline-secondary">Create account</a>
            @endauth
        </div>
    </section>

    <div class="row g-4 org-home-grid">
        <div class="col-lg-7">
            <section class="org-panel" aria-labelledby="events-heading">
                <div class="section-heading">
                    <h2 id="events-heading" class="h4 mb-0">Upcoming events</h2>
                </div>

                @forelse($eventsByMonth as $month => $events)
                    <h3 class="org-month">{{ $month }}</h3>
                    <ul class="org-event-list">
                        @foreach($events as $event)
                            @php
                                $endsOn = $event->ends_on && ! $event->ends_on->isSameDay($event->starts_on) ? $event->ends_on : null;
                            @endphp
                            <li class="org-event">
                                <div class="org-event-date" aria-hidden="true">
                                    <span>{{ $event->starts_on->format('M') }}</span>
                                    <strong>{{ $event->starts_on->format('j') }}</strong>
                                </div>
                                <div class="org-event-body">
                                    <h4 class="h6 mb-1">{{ $event->name }}</h4>
                                    <p class="text-muted small mb-0">
                                        {{ $event->starts_on->format('l, M j') }}@if($endsOn) &ndash; {{ $endsOn->format('l, M j') }}@endif
                                        @if($event->locations->isNotEmpty())
                                            &middot; {{ $event->locations->pluck('name')->join(', ') }}
                                        @endif
                                    </p>
                                    @if($event->description)
                                        <p class="small mt-1 mb-0">{{ \Illuminate\Support\Str::limit($event->description, 140) }}</p>
                                    @endif
                                </div>
                                <a href="{{ route('org.hours.index', ['org' => $org, 'event' => $event->id]) }}" class="btn btn-sm btn-outline-primary org-event-action">
                                    Log hours<span class="visually-hidden"> for {{ $event->name }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @empty
                    <div class="empty-state">
                        <p class="mb-0">No upcoming events are scheduled right now. You can still log hours for ordinary volunteering.</p>
                    </div>
                @endforelse
            </section>
        </div>

        <div class="col-lg-5">
            @if($children->isNotEmpty())
                <section class="org-panel mb-4" aria-labelledby="groups-heading">
                    <h2 id="groups-heading" class="h5">Groups in {{ $org->name }}</h2>
                    <ul class="org-link-list">
                        @foreach($children as $child)
                            <li><a href="{{ route('org.home', $child) }}">{{ $child->name }}</a></li>
                        @endforeach
                    </ul>
                </section>
            @endif

            <section class="org-panel" aria-labelledby="places-heading">
                <h2 id="places-heading" class="h5">Where to volunteer</h2>
                @if($locations->isNotEmpty())
                    <ul class="org-link-list org-place-list">
                        @foreach($locations as $location)
                            <li>
                                <a href="{{ route('org.hours.index', ['org' => $org, 'location' => $location->id]) }}" class="org-place">
                                    <span class="org-place-body">
                                        <span class="org-place-name">{{ $location->name }}</span>
                                        @if($location->description)<span class="org-place-desc">{{ \Illuminate\Support\Str::limit($location->description, 110) }}</span>@endif
                                    </span>
                                    <span class="org-place-action">Log hours <span aria-hidden="true">&rsaquo;</span><span class="visually-hidden"> at {{ $location->name }}</span></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    <p class="small text-muted mt-2 mb-0">Choose where you volunteered to start a log.</p>
                @else
                    <p class="text-muted small mb-0">Locations will appear here once they are added.</p>
                @endif
            </section>

        </div>
    </div>
</div>
@endsection
