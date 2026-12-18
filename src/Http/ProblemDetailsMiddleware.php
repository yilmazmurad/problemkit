<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit\Http;

use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;
use YilmazMurad\ProblemKit\ExceptionMapper;
use YilmazMurad\ProblemKit\Problem;

/**
 * PSR-15 middleware that catches Throwables and converts them into RFC 9457 Problem Details responses.
 */
final readonly class ProblemDetailsMiddleware implements MiddlewareInterface
{
    /** @var ?Closure(Throwable, ServerRequestInterface, Problem): void */
    private ?Closure $onError;

    /** @var ?Closure(ServerRequestInterface, Throwable): ?string */
    private ?Closure $instanceResolver;

    /**
     * @param ?callable(Throwable, ServerRequestInterface, Problem): void $onError
     * @param ?callable(ServerRequestInterface, Throwable): ?string $instanceResolver
     */
    public function __construct(
        private ProblemResponseFactory $responseFactory,
        private ExceptionMapper $exceptionMapper = new ExceptionMapper(),
        ?callable $onError = null,
        ?callable $instanceResolver = null,
        private bool $populateInstanceFromUri = true,
    ) {
        $this->onError = $onError !== null ? Closure::fromCallable($onError) : null;
        $this->instanceResolver = $instanceResolver !== null ? Closure::fromCallable($instanceResolver) : null;
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (Throwable $throwable) {
            $problem = $this->exceptionMapper->map($throwable);

            if ($problem->instance === null) {
                $instance = $this->resolveInstance($request, $throwable);
                if ($instance !== null && $instance !== '') {
                    $problem = $problem->withInstance($instance);
                }
            }

            if ($this->onError !== null) {
                ($this->onError)($throwable, $request, $problem);
            }

            return $this->responseFactory->createResponse($problem, $request);
        }
    }

    private function resolveInstance(ServerRequestInterface $request, Throwable $throwable): ?string
    {
        if ($this->instanceResolver !== null) {
            return ($this->instanceResolver)($request, $throwable);
        }

        if (!$this->populateInstanceFromUri) {
            return null;
        }

        $path = $request->getUri()->getPath();

        return $path !== '' ? $path : null;
    }
}
