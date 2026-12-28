<?php

namespace App\Game\OpenMu;

use RuntimeException;

/**
 * Reports that OpenMU could not answer, so nothing is known about the request.
 */
final class OpenMuApiUnavailable extends RuntimeException {}
