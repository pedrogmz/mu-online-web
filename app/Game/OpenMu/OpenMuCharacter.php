<?php

namespace App\Game\OpenMu;

/**
 * Carries the character data the OpenMU website API publishes in rankings, profiles and logins.
 */
final readonly class OpenMuCharacter
{
    /**
     * Creates one immutable character; the map is known only for the characters of a login.
     */
    public function __construct(
        public string $name,
        public string $className,
        public int $level,
        public int $masterLevel,
        public int $resets,
        public ?string $guildName = null,
        public ?string $mapName = null,
    ) {}

    /**
     * Reads one character of an API answer.
     *
     * @param  array<string, mixed>  $character
     */
    public static function fromAnswer(array $character): self
    {
        $guildName = (string) ($character['guildName'] ?? '');
        $mapName = (string) ($character['mapName'] ?? '');

        return new self(
            name: (string) ($character['name'] ?? ''),
            className: (string) ($character['className'] ?? ''),
            level: (int) ($character['level'] ?? 0),
            masterLevel: (int) ($character['masterLevel'] ?? 0),
            resets: (int) ($character['resets'] ?? 0),
            guildName: $guildName === '' ? null : $guildName,
            mapName: $mapName === '' ? null : $mapName,
        );
    }

    /**
     * Reads every character of a list and skips entries that are not one.
     *
     * @param  array<mixed>  $characters
     * @return list<self>
     */
    public static function listFromAnswer(array $characters): array
    {
        $result = [];

        foreach ($characters as $character) {
            if (is_array($character) && is_string($character['name'] ?? null)) {
                $result[] = self::fromAnswer($character);
            }
        }

        return $result;
    }
}
