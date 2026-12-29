@extends('layouts.app')

@section('title', __('ui.account.security_title'))

@section('content')
    <div class="shell py-10 lg:py-14">
        <section class="panel-card mx-auto max-w-2xl p-6 sm:p-8">
            <a href="{{ route('account.dashboard') }}" class="text-sm text-steel transition hover:text-white">← {{ __('ui.account.back_to_account') }}</a>
            <p class="kicker mt-6">{{ __('ui.account.security_password_kicker') }}</p>
            <h1 class="mt-3 font-display text-4xl text-white">{{ __('ui.account.security_password_heading') }}</h1>
            <p class="mt-3 text-sm leading-6 text-silver">{{ __('ui.account.password_help') }}</p>

            @if (session('accountStatus'))
                <div class="mt-6 rounded-2xl border border-emerald-300/25 bg-emerald-300/8 p-4 text-sm text-emerald-100" role="status">
                    {{ session('accountStatus') }}
                </div>
            @endif

            @if (! $gameWritesEnabled)
                <div class="mt-6 rounded-2xl border border-amber-300/20 bg-amber-300/8 p-4 text-sm text-amber-100">
                    {{ __('ui.account.credentials_unavailable') }}
                </div>
            @endif

            @if ($errors->any())
                <div class="mt-6 rounded-xl border border-crimson/35 bg-crimson/10 px-4 py-3 text-sm text-red-100" role="alert">
                    <ul class="grid gap-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form
                method="POST"
                action="{{ route('account.password.update') }}"
                class="mt-6 grid gap-5"
                x-data="{ passwordsVisible: false }"
            >
                @csrf
                @method('PUT')

                <label class="field-group">
                    <span>{{ __('ui.account.credentials_current_password') }}</span>
                    <input
                        type="password"
                        x-bind:type="passwordsVisible ? 'text' : 'password'"
                        name="currentPassword"
                        maxlength="{{ $passwordMaximumLength }}"
                        autocomplete="current-password"
                        required
                    >
                </label>

                @foreach ([
                    'password' => __('ui.account.credentials_new_password'),
                    'password_confirmation' => __('ui.account.credentials_repeat_password'),
                ] as $field => $label)
                    <label class="field-group">
                        <span>{{ $label }}</span>
                        <input
                            type="password"
                            x-bind:type="passwordsVisible ? 'text' : 'password'"
                            name="{{ $field }}"
                            minlength="4"
                            maxlength="{{ $passwordMaximumLength }}"
                            pattern="[A-Za-z0-9_\-]+"
                            autocomplete="new-password"
                            required
                        >
                    </label>
                @endforeach

                <label class="flex items-center gap-3 text-sm text-steel">
                    <input type="checkbox" class="size-4" x-on:change="passwordsVisible = $event.target.checked">
                    <span>{{ __('ui.account.credentials_show_passwords') }}</span>
                </label>

                <button type="submit" class="button button-primary" @disabled(! $gameWritesEnabled)>
                    {{ __('ui.account.security_password_heading') }}
                </button>
            </form>
        </section>
    </div>
@endsection
