@extends('layouts.app')

@section('title', __('ui.account.title'))

@section('content')
    <div class="shell py-10 lg:py-14">
        <section class="panel-card mx-auto max-w-2xl p-6 sm:p-8">
            <div class="eyebrow mb-4">{{ __('ui.account.eyebrow') }}</div>
            <p class="text-sm text-steel">{{ __('ui.account.signed_in_as') }}</p>
            <h1 class="mt-1 truncate font-display text-4xl text-white sm:text-5xl">{{ $account->username }}</h1>
            <x-play-online-button :url="$websiteSettings->webClientUrl" class="button-large mt-8" />
        </section>
    </div>
@endsection
