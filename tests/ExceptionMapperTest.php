<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit\Tests;

use DomainException;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use YilmazMurad\ProblemKit\Exception\ProblemException;
use YilmazMurad\ProblemKit\ExceptionMapper;
use YilmazMurad\ProblemKit\Problem;

final class ExceptionMapperTest extends TestCase
{
    public function testMapsProblemExceptionDirectly(): void
    {
        $problem = Problem::conflict('Email already registered.', instance: '/users');
        $exception = new ProblemException($problem);

        $mapper = new ExceptionMapper();
        $mapped = $mapper->map($exception);

        self::assertSame(409, $mapped->status);
        self::assertSame('Email already registered.', $mapped->detail);
        self::assertSame('/users', $mapped->instance);
        self::assertFalse($mapped->hasExtension('debug'));
    }

    public function testProductionModeHidesInternalExceptionDetails(): void
    {
        $mapper = new ExceptionMapper(debug: false, defaultDetail: 'An unexpected error occurred.');
        $mapped = $mapper->map(new RuntimeException('SQLSTATE[28000]: password leaked'));

        self::assertSame(500, $mapped->status);
        self::assertSame('Internal Server Error', $mapped->title);
        self::assertSame('An unexpected error occurred.', $mapped->detail);
        self::assertFalse($mapped->hasExtension('debug'));
    }

    public function testDebugModeAttachesDebugExtension(): void
    {
        $mapper = new ExceptionMapper(debug: true);
        $mapped = $mapper->map(new RuntimeException('Database timeout'));

        self::assertSame(500, $mapped->status);
        self::assertSame('Database timeout', $mapped->detail);
        self::assertTrue($mapped->hasExtension('debug'));

        $debug = $mapped->extension('debug');
        self::assertIsArray($debug);
        self::assertSame(RuntimeException::class, $debug['exception']);
        self::assertSame('Database timeout', $debug['message']);
        self::assertIsArray($debug['trace']);
    }

    public function testCustomRegisteredMappersMatchInOrder(): void
    {
        $mapper = (new ExceptionMapper())
            ->register(
                InvalidArgumentException::class,
                static fn (InvalidArgumentException $e): Problem => Problem::badRequest($e->getMessage()),
            )
            ->register(
                DomainException::class,
                static fn (DomainException $e): Problem => Problem::unprocessableEntity($e->getMessage()),
            );

        $badReq = $mapper->map(new InvalidArgumentException('Invalid cursor'));
        self::assertSame(400, $badReq->status);
        self::assertSame('Invalid cursor', $badReq->detail);

        $domain = $mapper->map(new DomainException('Order cannot be cancelled'));
        self::assertSame(422, $domain->status);
        self::assertSame('Order cannot be cancelled', $domain->detail);
    }
}
