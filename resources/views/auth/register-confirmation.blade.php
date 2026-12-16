@extends('layouts.guest')

@section('title', 'Check your email')

@section('content')
<div class="rounded-xl border border-base-content/10 bg-base-100 p-6 shadow-sm sm:p-8">
    <div class="mb-5 flex justify-center">
        <img src="{{ asset('new-nfa-logo.webp') }}" alt="NFA logo" class="size-16 object-contain">
    </div>

    <div class="mx-auto grid size-12 place-items-center rounded-full bg-primary/10 text-primary">
        <span class="icon-[tabler--mail-check] size-6" aria-hidden="true"></span>
    </div>

    <h1 class="text-center text-xl font-semibold">Registration submitted</h1>
    <p class="mt-3 text-sm">An Administrator must approve your branch assignment. After approval, a password setup link will be sent to your email address.</p>

    <div class="mt-6 text-center">
        <a href="{{ route('login') }}" class="btn btn-primary w-full">Go to login</a>
    </div>
</div>
@endsection
