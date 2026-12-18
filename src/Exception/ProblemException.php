<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit\Exception;

use RuntimeException;
use Throwable;
use YilmazMurad\ProblemKit\Problem;
use YilmazMurad\ProblemKit\ProblemConvertible;

/**
 * Throwable wrapper that carries an RFC 9457 Problem directly.
 */
final class ProblemException extends RuntimeException implements ProblemConvertible
{
    public function __construct(
        private readonly Problem $problem,
        ?Throwable $previous = null,
    ) {
        parent::__construct(
            $problem->detail ?? $problem->effectiveTitle(),
            $problem->status ?? 0,
            $previous,
        );
    }

    public function toProblem(): Problem
    {
        return $this->problem;
    }

    public function problem(): Problem
    {
        return $this->problem;
    }
}
