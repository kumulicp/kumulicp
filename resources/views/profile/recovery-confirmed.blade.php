@extends('layouts.notice')

@section('content')
    <main id="recoveryConfirmation" data-confirmed="{{ $confirmed ? 'true' : 'false' }}">
        @include('partials.notice-badge', ['ok' => $confirmed])
        <p>{{ $confirmed ? __('profile.recovery.confirmed') : __('profile.recovery.invalid') }}</p>
        <a id="continue" class="button" href="{{ url('/profile') }}">{{ __('profile.recovery.continue') }}</a>
    </main>
@endsection
