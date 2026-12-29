<?php

namespace App\Game\OpenMu;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Session\Session;

/**
 * Keeps the characters OpenMU returned at sign-in, because it lists them only for a verified password.
 */
final readonly class OpenMuSignInCharacters
{
    private const string SESSION_KEY = 'openmu_sign_in_characters';

    /**
     * Creates the store on the player's session.
     */
    public function __construct(private Session $session) {}

    /**
     * Replaces the characters with those of the sign-in that just happened.
     *
     * @param  list<OpenMuCharacter>  $characters
     */
    public function store(array $characters): void
    {
        $this->session->put(self::SESSION_KEY, [
            'signedInAt' => CarbonImmutable::now()->toIso8601String(),
            'characters' => array_map(get_object_vars(...), $characters),
        ]);
    }

    /**
     * Returns the characters of the last sign-in.
     *
     * @return list<OpenMuCharacter>
     */
    public function characters(): array
    {
        return array_map(
            static fn (array $character): OpenMuCharacter => new OpenMuCharacter(...$character),
            $this->session->get(self::SESSION_KEY.'.characters', []),
        );
    }

    /**
     * Returns when the player signed in, or null for a session from before the characters were kept.
     */
    public function signedInAt(): ?CarbonImmutable
    {
        $signedInAt = $this->session->get(self::SESSION_KEY.'.signedInAt');

        return is_string($signedInAt) ? CarbonImmutable::parse($signedInAt) : null;
    }
}
