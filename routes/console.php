<?php

use App\Game\Contracts\CharacterVipRepository;
use App\Game\Contracts\ItemEscrowRepository;
use App\Game\Contracts\ItemStorageRepository;
use App\Game\Contracts\MarketItemEscrowRepository;
use App\Game\Contracts\OnlineAccountRepository;
use App\Game\Contracts\ZenBankRepository;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/**
 * Displays a random framework quote in the console.
 */
Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * Skips a task whose game data the selected version does not offer.
 */
$gameVersionHas = static fn (string $repository): Closure => static fn (): bool => app()->bound($repository);

Schedule::command('vip:sync-pending')
    ->everyMinute()
    ->when($gameVersionHas(CharacterVipRepository::class))
    ->withoutOverlapping();

Schedule::command('market:sync-escrow')
    ->everyMinute()
    ->when($gameVersionHas(MarketItemEscrowRepository::class))
    ->withoutOverlapping();

Schedule::command('web-storage:sync')
    ->everyMinute()
    ->when($gameVersionHas(ItemEscrowRepository::class))
    ->withoutOverlapping();

Schedule::command('zen-bank:sync')
    ->everyMinute()
    ->when($gameVersionHas(ZenBankRepository::class))
    ->withoutOverlapping();

Schedule::command('credits:collect-online-time')
    ->everyMinute()
    ->when($gameVersionHas(OnlineAccountRepository::class))
    ->withoutOverlapping();

Schedule::command('credits:sync-item-exchanges')
    ->everyMinute()
    ->when($gameVersionHas(ItemStorageRepository::class))
    ->withoutOverlapping();

Schedule::command('invites:settle')
    ->everyTenMinutes()
    ->withoutOverlapping();
