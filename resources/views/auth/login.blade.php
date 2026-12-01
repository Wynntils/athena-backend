@extends('layouts.app')

@section('title', 'Sign in')

@section('content')
    <div class="signin">
        <div class="signin-panel">
            <img src="https://cdn.wynntils.com/athena_logo_1600x1600.png" alt="Athena">
            <h1>Sign in to Athena</h1>
            <p>Crash reports are available to Wynntils staff.</p>

            @if (isset($errors) && $errors->any())
                <div class="alert alert-danger text-start">
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            @endif

            @if (request('error'))
                <div class="alert alert-danger text-start">{{ request('error') }}</div>
            @endif

            <a class="btn btn-discord" href="{{ route('oauth.redirect', ['discord']) }}">
                <i class="bi bi-discord" aria-hidden="true"></i> Continue with Discord
            </a>
            <a class="btn btn-secondary" href="{{ route('oauth.redirect', ['minecraft']) }}">
                <i class="bi bi-microsoft" aria-hidden="true"></i> Continue with Microsoft
            </a>
        </div>
    </div>
@endsection
