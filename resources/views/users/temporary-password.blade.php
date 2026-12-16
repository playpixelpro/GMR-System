@extends('layouts.app')

@section('title', 'Temporary Password')

@section('content')
<div class="mx-auto max-w-lg rounded-xl border border-base-content/10 bg-base-100 p-6">
    <h1 class="text-xl font-semibold">Temporary password for {{ $user->name }}</h1>
    <p class="mt-1 text-sm text-base-content/70">{{ $user->email }}</p>

    <p class="mt-4 text-sm">This password is shown only on this confirmation. Share it privately with the user. They must change it at their next sign-in.</p>

    <div class="mt-4 space-y-1">
        <label for="temporary-password" class="text-sm font-semibold">Temporary password</label>
        <input id="temporary-password" class="input input-bordered w-full font-mono" type="text" value="{{ $temporaryPassword }}" readonly autocomplete="off">
        <p class="text-xs text-base-content/70">Expires {{ $user->temporary_password_expires_at->format('M j, Y g:i A') }}.</p>
    </div>

    <a href="{{ route('users.index') }}" class="btn btn-primary btn-sm mt-6">Back to Users</a>
</div>
@endsection
