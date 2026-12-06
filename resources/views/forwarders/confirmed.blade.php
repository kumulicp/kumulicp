@extends('layouts.notice')

@section('content')
    <main id="forwarderConfirmation" data-confirmed="{{ $confirmed ? 'true' : 'false' }}">
        @include('partials.notice-badge', ['ok' => $confirmed])
        <p>{{ $confirmed ? __('messages.notification.forwarder.confirmed') : __('messages.notification.forwarder.invalid') }}</p>
    </main>
@endsection
