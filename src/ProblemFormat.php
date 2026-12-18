<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit;

/**
 * Supported RFC 9457 Problem Details media types.
 */
enum ProblemFormat: string
{
    case Json = 'application/problem+json';
    case Xml = 'application/problem+xml';

    public function contentTypeHeader(): string
    {
        return $this->value . '; charset=utf-8';
    }
}
