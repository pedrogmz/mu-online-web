<?php

namespace App\Game\OpenMu;

/**
 * Identifies the scheduled OpenMU events by the stable plugin id the website API returns.
 */
enum OpenMuEvent: string
{
    case BloodCastle = '95e68c14-ad87-4b3c-af46-45b8f1c3bc2a';
    case ChaosCastle = '3ad96a70-ed24-4979-80b8-169e461e548f';
    case DevilSquare = '61c61a58-211e-4d6a-9ea1-d25e0c4a47c5';
    case GoldenInvasion = '06d18a9e-2919-4c17-9dbc-6e4f7756495c';
    case HappyHour = '6542e452-9780-45b8-85ae-4036422e9a6e';
    case IllusionTemple = '3ad96a70-ed24-4979-80b8-169e464e545f';
    case Kanturu = 'a8f3c2d1-9e74-4ecb-8963-08a3697278c4';
    case MossMerchant = '477c42de-c6bd-4435-bdd1-e39be267f7cb';
    case RedDragonInvasion = '548a76cc-242c-441c-bc9d-6c22745a2d72';
    case WhiteWizardInvasion = '4b5d0f55-5b26-4447-b9c0-c272e5d0a141';

    /**
     * Returns the stable key used by event cards and translations.
     */
    public function key(): string
    {
        return match ($this) {
            self::BloodCastle => 'blood-castle',
            self::ChaosCastle => 'chaos-castle',
            self::DevilSquare => 'devil-square',
            self::GoldenInvasion => 'golden-invasion',
            self::HappyHour => 'happy-hour',
            self::IllusionTemple => 'illusion-temple',
            self::Kanturu => 'kanturu',
            self::MossMerchant => 'moss-merchant',
            self::RedDragonInvasion => 'red-dragon-invasion',
            self::WhiteWizardInvasion => 'white-wizard-invasion',
        };
    }

    /**
     * Returns the color accent of the event card.
     */
    public function accent(): string
    {
        return match ($this) {
            self::BloodCastle, self::RedDragonInvasion => 'crimson',
            self::GoldenInvasion, self::HappyHour, self::MossMerchant => 'amber',
            default => 'violet',
        };
    }
}
