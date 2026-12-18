<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit;

use Closure;
use Throwable;

/**
 * Maps arbitrary PHP Throwables to RFC 9457 Problem objects with safe production defaults.
 */
final class ExceptionMapper
{
    /** @var list<array{class: class-string<Throwable>, mapper: Closure(Throwable): Problem}> */
    private array $mappers = [];

    /**
     * @param bool $debug When true, attaches sanitized exception details in a `debug` extension member.
     * @param ?string $defaultDetail Optional safe message for unmapped Throwables in production mode.
     */
    public function __construct(
        private readonly bool $debug = false,
        private readonly ?string $defaultDetail = null,
    ) {
    }

    /**
     * Register a custom mapper for a specific exception class or interface.
     *
     * @template T of Throwable
     * @param class-string<T> $exceptionClass
     * @param callable(T): Problem $mapper
     */
    public function register(string $exceptionClass, callable $mapper): self
    {
        /** @var Closure(Throwable): Problem $closure */
        $closure = Closure::fromCallable($mapper);
        $this->mappers[] = [
            'class' => $exceptionClass,
            'mapper' => $closure,
        ];

        return $this;
    }

    public function map(Throwable $throwable): Problem
    {
        $problem = $this->resolveBaseProblem($throwable);

        if ($this->debug && !$problem->hasExtension('debug')) {
            $problem = $problem->withExtension('debug', $this->buildDebugInfo($throwable));
        }

        return $problem;
    }

    private function resolveBaseProblem(Throwable $throwable): Problem
    {
        if ($throwable instanceof ProblemConvertible) {
            return $throwable->toProblem();
        }

        foreach ($this->mappers as $entry) {
            if ($throwable instanceof $entry['class']) {
                return ($entry['mapper'])($throwable);
            }
        }

        $detail = $this->debug
            ? ($throwable->getMessage() !== '' ? $throwable->getMessage() : $this->defaultDetail)
            : $this->defaultDetail;

        return Problem::internalServerError(detail: $detail);
    }

    /**
     * @return array{exception: class-string<Throwable>, message: string, file: string, line: int, trace: list<string>}
     */
    private function buildDebugInfo(Throwable $throwable): array
    {
        $frames = [];
        foreach (array_slice($throwable->getTrace(), 0, 10) as $frame) {
            $location = isset($frame['file'], $frame['line'])
                ? sprintf('%s:%d', $frame['file'], $frame['line'])
                : '[internal]';
            $call = isset($frame['class'])
                ? sprintf('%s%s%s()', $frame['class'], $frame['type'] ?? '::', $frame['function'])
                : sprintf('%s()', $frame['function']);
            $frames[] = sprintf('%s %s', $location, $call);
        }

        return [
            'exception' => $throwable::class,
            'message' => $throwable->getMessage(),
            'file' => $throwable->getFile(),
            'line' => $throwable->getLine(),
            'trace' => $frames,
        ];
    }
}
