<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit;

/**
 * Negotiates between `application/problem+json` and `application/problem+xml` from an HTTP Accept header.
 */
final class ContentNegotiator
{
    public function __construct(
        private readonly ProblemFormat $default = ProblemFormat::Json,
    ) {
    }

    public function negotiate(string $acceptHeader): ProblemFormat
    {
        $trimmed = trim($acceptHeader);
        if ($trimmed === '') {
            return $this->default;
        }

        $jsonScore = $this->bestScoreFor($trimmed, [
            'application/problem+json' => 4,
            'application/json' => 3,
            'application/*' => 2,
            '*/*' => 1,
        ]);

        $xmlScore = $this->bestScoreFor($trimmed, [
            'application/problem+xml' => 4,
            'application/xml' => 3,
            'text/xml' => 3,
            'application/*' => 2,
            '*/*' => 1,
        ]);

        if ($jsonScore === null && $xmlScore === null) {
            return $this->default;
        }

        if ($jsonScore === null) {
            return ProblemFormat::Xml;
        }

        if ($xmlScore === null) {
            return ProblemFormat::Json;
        }

        if ($xmlScore['q'] > $jsonScore['q']) {
            return ProblemFormat::Xml;
        }

        if ($jsonScore['q'] > $xmlScore['q']) {
            return ProblemFormat::Json;
        }

        if ($xmlScore['specificity'] > $jsonScore['specificity']) {
            return ProblemFormat::Xml;
        }

        if ($jsonScore['specificity'] > $xmlScore['specificity']) {
            return ProblemFormat::Json;
        }

        return $this->default;
    }

    /**
     * @param array<string, int> $patterns Map of media range => specificity rank.
     * @return array{q: float, specificity: int}|null
     */
    private function bestScoreFor(string $acceptHeader, array $patterns): ?array
    {
        $best = null;

        foreach (explode(',', $acceptHeader) as $part) {
            $parsed = $this->parseMediaRange($part);
            if ($parsed === null) {
                continue;
            }

            $type = $parsed['type'];
            if (!array_key_exists($type, $patterns)) {
                continue;
            }

            $specificity = $patterns[$type];
            $q = $parsed['q'];

            if ($best === null || $specificity > $best['specificity'] || ($specificity === $best['specificity'] && $q > $best['q'])) {
                $best = ['q' => $q, 'specificity' => $specificity];
            }
        }

        if ($best === null || $best['q'] <= 0.0) {
            return null;
        }

        return $best;
    }

    /**
     * @return array{type: string, q: float}|null
     */
    private function parseMediaRange(string $range): ?array
    {
        $segments = explode(';', trim($range));
        $type = strtolower(trim($segments[0]));
        if ($type === '' || !str_contains($type, '/')) {
            return null;
        }

        $q = 1.0;
        $count = count($segments);
        for ($i = 1; $i < $count; $i++) {
            $param = trim($segments[$i]);
            if ($param === '' || !str_contains($param, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $param, 2);
            if (strtolower(trim($key)) !== 'q') {
                continue;
            }

            $rawQ = trim($value);
            if (!is_numeric($rawQ)) {
                return null;
            }

            $parsedQ = (float) $rawQ;
            if ($parsedQ < 0.0 || $parsedQ > 1.0) {
                return null;
            }

            $q = $parsedQ;
            break;
        }

        return ['type' => $type, 'q' => $q];
    }
}
