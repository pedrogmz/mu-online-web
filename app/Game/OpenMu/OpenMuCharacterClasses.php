<?php

namespace App\Game\OpenMu;

use App\Game\Versions\CharacterClassDefinition;
use App\Game\Versions\MuEmuSeason6\MuEmuSeason6Profile;
use App\Stats\CharacterStats;

/**
 * Lists the OpenMU character classes under the class numbers OpenMU uses.
 *
 * The Season 6 classes reuse the shared catalog; the newer class lines exist only in OpenMU.
 */
final readonly class OpenMuCharacterClasses
{
    /** OpenMU class numbers by the key of the shared Season 6 catalog. */
    private const array SEASON_SIX_NUMBERS = [
        'dw' => 0, 'sm' => 2, 'gm' => 3,
        'dk' => 4, 'bk' => 6, 'bm' => 7,
        'fe' => 8, 'me' => 10, 'he' => 11,
        'mg' => 12, 'dm' => 13,
        'dl' => 16, 'le' => 17,
        'su' => 20, 'bs' => 22, 'di' => 23,
        'rf' => 24, 'fm' => 25,
    ];

    /**
     * Creates the catalog on top of the shared Season 6 classes.
     */
    public function __construct(private MuEmuSeason6Profile $seasonSixCatalog) {}

    /**
     * Returns every class, evolutions included.
     *
     * @return list<CharacterClassDefinition>
     */
    public function all(): array
    {
        $classes = [];

        foreach ($this->seasonSixCatalog->classes() as $class) {
            $previousClass = $class->previousClassCode === null
                ? null
                : $this->seasonSixCatalog->classForCode($class->previousClassCode);

            $classes[] = new CharacterClassDefinition(
                code: self::SEASON_SIX_NUMBERS[$class->key],
                key: $class->key,
                abbreviation: $class->abbreviation,
                name: $class->name,
                image: $class->image,
                family: $class->family,
                evolutionTier: $class->evolutionTier,
                previousClassCode: $previousClass === null ? null : self::SEASON_SIX_NUMBERS[$previousClass->key],
                imagePosition: $class->imagePosition,
            );
        }

        return [
            ...$classes,
            new CharacterClassDefinition(28, 'gl', 'GL', 'Grow Lancer', '/images/characters/muonline-web-grow-lancer.png', 'grow-lancer', 1),
            new CharacterClassDefinition(30, 'ml', 'ML', 'Mirage Lancer', '/images/characters/muonline-web-grow-lancer.png', 'grow-lancer', 2, 28),
            new CharacterClassDefinition(31, 'shl', 'SHL', 'Shining Lancer', '/images/characters/muonline-web-grow-lancer.png', 'grow-lancer', 3, 30),
            new CharacterClassDefinition(32, 'rw', 'RW', 'Rune Wizard', '/images/characters/muonline-web-rune-wizard.png', 'rune-wizard', 1),
            new CharacterClassDefinition(34, 'rsm', 'RSM', 'Rune Spell Master', '/images/characters/muonline-web-rune-wizard.png', 'rune-wizard', 2, 32),
            new CharacterClassDefinition(35, 'grm', 'GRM', 'Grand Rune Master', '/images/characters/muonline-web-rune-wizard.png', 'rune-wizard', 3, 34),
            new CharacterClassDefinition(36, 'ik', 'IK', 'Illusion Knight', '/images/characters/muonline-web-illusion-knight.png', 'illusion-knight', 1),
            new CharacterClassDefinition(38, 'mk', 'MK', 'Mirage Knight', '/images/characters/muonline-web-illusion-knight.png', 'illusion-knight', 2, 36),
            new CharacterClassDefinition(39, 'im', 'IM', 'Illusion Master', '/images/characters/muonline-web-illusion-knight.png', 'illusion-knight', 3, 38),
        ];
    }

    /**
     * Resolves one OpenMU class number, or returns null when it is unknown.
     */
    public function forNumber(int $classNumber): ?CharacterClassDefinition
    {
        return array_find(
            $this->all(),
            static fn (CharacterClassDefinition $class): bool => $class->code === $classNumber,
        );
    }

    /**
     * Resolves one class-filter key, or returns null when it is unknown.
     */
    public function forKey(string $classKey): ?CharacterClassDefinition
    {
        return array_find(
            $this->all(),
            static fn (CharacterClassDefinition $class): bool => $class->key === $classKey,
        );
    }

    /**
     * Resolves the class name the website API returns, or null when an operator renamed the class.
     */
    public function forName(string $className): ?CharacterClassDefinition
    {
        return array_find(
            $this->all(),
            static fn (CharacterClassDefinition $class): bool => strcasecmp($class->name, $className) === 0,
        );
    }

    /**
     * Returns the class number of the shared Season 6 catalog, or null for the newer class lines.
     */
    public function seasonSixCode(int $classNumber): ?int
    {
        $key = array_search($classNumber, self::SEASON_SIX_NUMBERS, true);

        return $key === false
            ? null
            : $this->seasonSixCatalog->classForKey($key)?->code;
    }

    /**
     * Returns the level-one attributes of a newer class line, or null for any other class.
     */
    public function newerBaseStats(int $classNumber): ?CharacterStats
    {
        return match ($this->forNumber($classNumber)?->family) {
            'grow-lancer' => CharacterStats::fromArray([
                'strength' => 30, 'agility' => 30, 'vitality' => 25, 'energy' => 24,
            ]),
            'rune-wizard' => CharacterStats::fromArray([
                'strength' => 13, 'agility' => 18, 'vitality' => 14, 'energy' => 40,
            ]),
            'illusion-knight' => CharacterStats::fromArray([
                'strength' => 25, 'agility' => 28, 'vitality' => 15, 'energy' => 10,
            ]),
            default => null,
        };
    }
}
