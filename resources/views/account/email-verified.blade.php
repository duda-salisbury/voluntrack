@extends('layouts.app')

@section('title', 'Email confirmed')

@section('content')
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-7 col-lg-6">
            <section class="org-panel text-center" aria-labelledby="verified-heading">
                <div class="verified-mark" aria-hidden="true">&check;</div>
                <h1 id="verified-heading" class="h3 mt-3">{{ $alreadyConfirmed ? 'Your email is already confirmed' : 'Your email is confirmed' }}</h1>
                <p class="text-muted mb-4">Thanks for keeping your volunteer account up to date.</p>
                @if($signedIn)
                    <a href="{{ route('account.hours') }}" class="btn btn-log btn-lg w-100">See my volunteer hours</a>
                @else
                    <a href="{{ route('home') }}" class="btn btn-log btn-lg w-100">Find your organization</a>
                    <p class="small text-muted mt-3 mb-0">Sign in with your organization's page to see your hours.</p>
                @endif
            </section>
        </div>
    </div>
</div>
@endsection
