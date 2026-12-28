<?php

namespace App\Http\Controllers;

use App\Game\Versions\Contracts\GameVersionProfile;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Chooses the account page the active game profile can fill with data.
 */
final readonly class AccountPageController
{
    /**
     * Creates the controller with the active profile.
     */
    public function __construct(
        private GameVersionProfile $versionProfile,
        private Container $container,
    ) {}

    /**
     * Shows the account alone when the game server API owns it, or the complete dashboard otherwise.
     */
    public function __invoke(Request $request): View
    {
        if ($this->versionProfile->capabilities()->accountsThroughApi) {
            return view('account.overview', ['account' => $request->user()]);
        }

        // The dashboard needs game database adapters, so it is built only for profiles that have them.
        return $this->container->call([$this->container->make(AccountDashboardController::class), '__invoke']);
    }
}
