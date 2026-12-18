<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit\Tests;

use Nyholm\Psr7\Factory\Psr17Factory;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Throwable;
use YilmazMurad\ProblemKit\Exception\ProblemException;
use YilmazMurad\ProblemKit\ExceptionMapper;
use YilmazMurad\ProblemKit\Http\ProblemDetailsMiddleware;
use YilmazMurad\ProblemKit\Http\ProblemResponseFactory;
use YilmazMurad\ProblemKit\Problem;
use YilmazMurad\ProblemKit\ProblemParser;

final class HttpIntegrationTest extends TestCase
{
    private ProblemResponseFactory $responseFactory;
    private ProblemParser $parser;

    protected function setUp(): void
    {
        $psr17 = new Psr17Factory();
        $this->responseFactory = new ProblemResponseFactory(
            responseFactory: $psr17,
            streamFactory: $psr17,
            contentLanguage: 'en',
        );
        $this->parser = new ProblemParser();
    }

    public function testResponseFactoryAddsRetryAfterAndAllowHeaders(): void
    {
        $rateLimited = Problem::tooManyRequests('Rate limit exceeded', retryAfter: 45);
        $res429 = $this->responseFactory->createResponse($rateLimited);

        self::assertSame(429, $res429->getStatusCode());
        self::assertSame('application/problem+json; charset=utf-8', $res429->getHeaderLine('Content-Type'));
        self::assertSame('en', $res429->getHeaderLine('Content-Language'));
        self::assertSame('45', $res429->getHeaderLine('Retry-After'));

        $methodNotAllowed = Problem::methodNotAllowed(['GET', 'HEAD'], 'POST not allowed');
        $res405 = $this->responseFactory->createResponse($methodNotAllowed);

        self::assertSame(405, $res405->getStatusCode());
        self::assertSame('GET, HEAD', $res405->getHeaderLine('Allow'));
    }

    public function testMiddlewarePassesThroughSuccessfulResponses(): void
    {
        $middleware = new ProblemDetailsMiddleware($this->responseFactory);
        $request = new ServerRequest('GET', 'https://api.example.com/health');

        $handler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(200, ['Content-Type' => 'application/json'], '{"ok":true}');
            }
        };

        $response = $middleware->process($request, $handler);
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('{"ok":true}', (string) $response->getBody());
    }

    public function testMiddlewareCatchesThrowableAndNegotiatesJson(): void
    {
        $logged = [];
        $middleware = new ProblemDetailsMiddleware(
            responseFactory: $this->responseFactory,
            exceptionMapper: new ExceptionMapper(debug: false, defaultDetail: 'Internal error'),
            onError: static function (Throwable $e, ServerRequestInterface $req, Problem $problem) use (&$logged): void {
                $logged[] = [$e->getMessage(), $req->getUri()->getPath(), $problem->status];
            },
        );

        $request = new ServerRequest('POST', 'https://api.example.com/v1/orders', [
            'Accept' => 'application/problem+json',
        ]);

        $handler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new RuntimeException('secret db error');
            }
        };

        $response = $middleware->process($request, $handler);

        self::assertSame(500, $response->getStatusCode());
        self::assertSame('application/problem+json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('Accept', $response->getHeaderLine('Vary'));

        $parsed = $this->parser->fromJson((string) $response->getBody());
        self::assertSame('about:blank', $parsed->type);
        self::assertSame(500, $parsed->status);
        self::assertSame('Internal error', $parsed->detail);
        self::assertSame('/v1/orders', $parsed->instance);

        self::assertCount(1, $logged);
        self::assertSame(['secret db error', '/v1/orders', 500], $logged[0]);
    }

    public function testMiddlewareNegotiatesXmlAndUsesCustomInstanceResolver(): void
    {
        $middleware = new ProblemDetailsMiddleware(
            responseFactory: $this->responseFactory,
            instanceResolver: static fn (ServerRequestInterface $req): string => 'urn:request:' . $req->getHeaderLine('X-Request-Id'),
        );

        $request = new ServerRequest('GET', 'https://api.example.com/v1/accounts/9', [
            'Accept' => 'application/problem+xml',
            'X-Request-Id' => 'req-9981',
        ]);

        $handler = new class () implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new ProblemException(
                    Problem::notFound('Account 9 does not exist.')->withExtension('accountId', 9),
                );
            }
        };

        $response = $middleware->process($request, $handler);

        self::assertSame(404, $response->getStatusCode());
        self::assertSame('application/problem+xml; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('Accept', $response->getHeaderLine('Vary'));

        $parsed = $this->parser->fromXml((string) $response->getBody());
        self::assertSame(404, $parsed->status);
        self::assertSame('Account 9 does not exist.', $parsed->detail);
        self::assertSame('urn:request:req-9981', $parsed->instance);
        self::assertSame(9, $parsed->extension('accountId'));
    }
}
