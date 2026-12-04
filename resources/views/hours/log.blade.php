@extends('layouts.app')

@section('title', 'Log Volunteer Hours')
@section('body-class', 'volunteer-log-page')

@section('content')
<div class="container volunteer-form">
    <div id="form-container">
        <nav class="small mb-2" aria-label="Organization"><a href="{{ route('org.home', $org) }}" class="link-secondary">&larr; {{ $org->name }}</a></nav>
        <header class="volunteer-form-heading">
            <h1>{{ $org->config->welcomeTitle }}</h1>
            <p class="text-muted mb-0">{{ $org->config->welcomeMessage }}</p>
        </header>
        @include('hours.partials.form')
    </div>
</div>
@endsection
