<?php

namespace App\Game\Versions;

/**
 * Describes one character attribute exposed by a version profile.
 */
final readonly class CharacterStatDefinition
{
    private const array SPANISH_LABELS = [
        'strength' => 'Fuerza',
        'agility' => 'Agilidad',
        'vitality' => 'Vitalidad',
        'energy' => 'Energía',
        'command' => 'Mando',
    ];

    /**
     * Creates one attribute with localized labels and its legacy column mapping.
     */
    public function __construct(
        public string $key,
        public string $labelEn,
        public string $labelBg,
        public string $databaseColumn,
        public int $minimum,
        public int $maximum,
    ) {}

    /**
     * Returns the configured label with English fallback.
     */
    public function localizedLabel(string $locale): string
    {
        if ($locale === 'bg' && $this->labelBg !== '') {
            return $this->labelBg;
        }

        if ($locale === 'es') {
            return self::SPANISH_LABELS[$this->key] ?? $this->labelEn;
        }

        return $this->labelEn;
    }

    /**
     * Converts the definition to the account-panel shape.
     *
     * @return array{key: string, label: string, minimum: int, maximum: int}
     */
    public function toClientArray(string $locale): array
    {
        return [
            'key' => $this->key,
            'label' => $this->localizedLabel($locale),
            'minimum' => $this->minimum,
            'maximum' => $this->maximum,
        ];
    }
}
