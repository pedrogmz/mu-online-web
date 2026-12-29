<?php

namespace App\Game\OpenMu;

/**
 * Names the decisions of OpenMU about a password change.
 */
enum OpenMuPasswordChange
{
    case Changed;
    case CurrentPasswordWrong;
    case AccountOnline;
    case OfflineLeveling;
}
