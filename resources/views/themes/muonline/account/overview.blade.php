@inject('moduleManager', 'App\Modules\ModuleManager')
@extends('layouts.app')

@section('title', __('ui.account.title'))

@section('content')
    <div class="shell py-10 lg:py-14">
        <section class="panel-card mx-auto max-w-2xl p-6 sm:p-8">
            <div class="eyebrow mb-4">{{ __('ui.account.eyebrow') }}</div>
            <p class="text-sm text-steel">{{ __('ui.account.signed_in_as') }}</p>
            <h1 class="mt-1 truncate font-display text-4xl text-white sm:text-5xl">{{ $account->username }}</h1>
            <div class="mt-8 flex flex-wrap gap-3">
                <x-play-online-button :url="$websiteSettings->webClientUrl" class="button-large" />
                @if ($moduleManager->enabled(\App\Modules\ServerModule::AccountSecurity))
                    <a href="{{ route('account.security.index') }}" class="button button-ghost button-large">
                        {{ __('ui.account.security_password_heading') }}
                    </a>
                @endif
            </div>
        </section>

        @if ($signedInAt !== null)
            <section class="panel-card mx-auto mt-6 max-w-2xl p-6 sm:p-8" aria-labelledby="characters-heading">
                <h2 id="characters-heading" class="text-2xl font-semibold text-white">{{ __('ui.account.navigation.characters') }}</h2>
                @if ($characters === [])
                    <p class="mt-4 text-silver">{{ __('ui.account.sign_in_characters_empty') }}</p>
                @else
                    <p class="mt-2 text-sm text-steel">
                        {{ __('ui.account.sign_in_characters_help', ['time' => $signedInAt->setTimezone((string) config('game.content_timezone'))->format('Y-m-d H:i')]) }}
                    </p>
                    <ul class="mt-5 grid grid-cols-1 gap-3">
                        @foreach ($characters as $character)
                            <li class="flex items-center gap-4 rounded-2xl border border-white/8 bg-white/[0.025] p-4">
                                <img src="{{ $character['image'] }}" alt="" class="size-14 shrink-0 rounded-xl object-cover object-top" loading="lazy">
                                <div class="min-w-0 flex-1">
                                    <h3 class="truncate font-semibold">
                                        <a href="{{ route('characters.show', $character['name']) }}" class="text-white transition hover:text-gold">{{ $character['name'] }}</a>
                                    </h3>
                                    <p class="mt-1 truncate text-sm text-steel">{{ implode(' · ', array_filter([$character['class'], $character['map']])) }}</p>
                                </div>
                                <dl class="flex shrink-0 gap-5 text-right">
                                    <div class="flex flex-col-reverse">
                                        <dt class="text-xs text-steel">{{ __('ui.home.level') }}</dt>
                                        <dd class="font-semibold text-white">{{ $character['level'] }}</dd>
                                    </div>
                                    <div class="flex flex-col-reverse">
                                        <dt class="text-xs text-steel">{{ __('ui.home.resets') }}</dt>
                                        <dd class="font-semibold text-white">{{ $character['resets'] }}</dd>
                                    </div>
                                </dl>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </section>
        @endif
    </div>
@endsection
