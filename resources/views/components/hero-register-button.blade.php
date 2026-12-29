{{-- Leads new players to registration when the main button opens the browser game directly. --}}
@inject('moduleManager', 'App\Modules\ModuleManager')
@props(['webClientUrl'])

@if ($webClientUrl !== null && ! auth('web')->check() && $moduleManager->enabled(\App\Modules\ServerModule::Registration))
    <a href="{{ route('register') }}" {{ $attributes->class(['button', 'button-ghost', 'button-large']) }}>{{ __('ui.registration.submit') }}</a>
@endif
