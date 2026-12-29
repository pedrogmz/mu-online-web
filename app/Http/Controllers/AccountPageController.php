<?php

namespace App\Http\Controllers;

use App\Game\OpenMu\OpenMuCharacter;
use App\Game\OpenMu\OpenMuCharacterClasses;
use App\Game\OpenMu\OpenMuSignInCharacters;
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
            $signInCharacters = $this->container->make(OpenMuSignInCharacters::class);

            return view('account.overview', [
                'account' => $request->user(),
                'characters' => $this->characterRows($signInCharacters->characters()),
                'signedInAt' => $signInCharacters->signedInAt(),
            ]);
        }

        // The dashboard needs game database adapters, so it is built only for profiles that have them.
        return $this->container->call([$this->container->make(AccountDashboardController::class), '__invoke']);
    }

    /**
     * Prepares the characters with the class name and portrait of the active version.
     *
     * @param  list<OpenMuCharacter>  $characters
     * @return list<array{name: string, class: string, image: string, level: int, resets: int, map: string|null}>
     */
    private function characterRows(array $characters): array
    {
        $classes = $this->container->make(OpenMuCharacterClasses::class);
        $rows = [];

        foreach ($characters as $character) {
            $class = $classes->forName($character->className);
            $rows[] = [
                'name' => $character->name,
                'class' => $class?->name ?? $character->className,
                'image' => $class?->image ?? '/images/characters/muonline-web-dark-knight.png',
                'level' => $character->level + $character->masterLevel,
                'resets' => $character->resets,
                'map' => $character->mapName,
            ];
        }

        return $rows;
    }
}
