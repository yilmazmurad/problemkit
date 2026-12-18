<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit\Exception;

use InvalidArgumentException;

/**
 * Thrown when a Problem Details payload or member violates RFC 9457 constraints.
 */
final class InvalidProblemException extends InvalidArgumentException
{
}
