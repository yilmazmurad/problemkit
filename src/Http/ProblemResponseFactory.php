<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit\Http;

use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use YilmazMurad\ProblemKit\ContentNegotiator;
use YilmazMurad\ProblemKit\Problem;
use YilmazMurad\ProblemKit\ProblemFormat;
use YilmazMurad\ProblemKit\ProblemSerializer;

/**
 * Creates RFC 9457 compliant PSR-7 responses from Problem objects.
 */
final readonly class ProblemResponseFactory
{
    public function __construct(
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
        private ProblemSerializer $serializer = new ProblemSerializer(),
        private ContentNegotiator $negotiator = new ContentNegotiator(),
        private bool $prettyPrint = false,
        private ?string $contentLanguage = null,
    ) {
    }

    public function createResponse(
        Problem $problem,
        ?ServerRequestInterface $request = null,
        ?ProblemFormat $format = null,
    ): ResponseInterface {
        $negotiated = false;
        if ($format === null) {
            if ($request !== null) {
                $format = $this->negotiator->negotiate($request->getHeaderLine('Accept'));
                $negotiated = true;
            } else {
                $format = ProblemFormat::Json;
            }
        }

        $body = $this->serializer->serialize($problem, $format, $this->prettyPrint);
        $status = $problem->effectiveStatus(500);

        $response = $this->responseFactory
            ->createResponse($status)
            ->withHeader('Content-Type', $format->contentTypeHeader())
            ->withBody($this->streamFactory->createStream($body));

        if ($negotiated) {
            $response = $response->withAddedHeader('Vary', 'Accept');
        }

        if ($this->contentLanguage !== null && $this->contentLanguage !== '') {
            $response = $response->withHeader('Content-Language', $this->contentLanguage);
        }

        if (($status === 429 || $status === 503) && $problem->hasExtension('retryAfter')) {
            $retryAfter = $problem->extension('retryAfter');
            if (is_int($retryAfter) && $retryAfter >= 0) {
                $response = $response->withHeader('Retry-After', (string) $retryAfter);
            }
        }

        if ($status === 405 && $problem->hasExtension('allowedMethods')) {
            $allowed = $problem->extension('allowedMethods');
            if (is_array($allowed) && $allowed !== []) {
                $methods = array_values(array_filter($allowed, static fn (mixed $m): bool => is_string($m) && $m !== ''));
                if ($methods !== []) {
                    $response = $response->withHeader('Allow', implode(', ', $methods));
                }
            }
        }

        return $response;
    }
}
