<?php

namespace App\Services\Extraction;

use RuntimeException;

/**
 * Tika is away, has the wrong version or other settings than NextSearch needs.
 * The document is not to blame: it waits and does not count as a failed attempt.
 */
class TextServiceNotReadyException extends RuntimeException {}
