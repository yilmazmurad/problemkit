<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit;

/**
 * Implemented by domain exceptions or objects that can represent themselves as an RFC 9457 Problem.
 */
interface ProblemConvertible
{
    public function toProblem(): Problem;
}
