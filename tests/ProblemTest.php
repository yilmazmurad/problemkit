<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit\Tests;

use PHPUnit\Framework\TestCase;
use YilmazMurad\ProblemKit\Exception\InvalidProblemException;
use YilmazMurad\ProblemKit\FieldError;
use YilmazMurad\ProblemKit\HttpStatus;
use YilmazMurad\ProblemKit\Problem;

final class ProblemTest extends TestCase
{
    public function testDefaultsToAboutBlank(): void
    {
        $problem = new Problem();

        self::assertSame('about:blank', $problem->type);
        self::assertTrue($problem->isAboutBlank());
        self::assertNull($problem->status);
        self::assertNull($problem->title);
        self::assertSame('Error', $problem->effectiveTitle());
        self::assertSame(500, $problem->effectiveStatus());
        self::assertSame(400, $problem->effectiveStatus(400));
    }

    public function testFromStatusPopulatesStandardReasonPhrase(): void
    {
        $problem = Problem::fromStatus(404, detail: 'Order #42 does not exist.', instance: '/orders/42');

        self::assertSame('about:blank', $problem->type);
        self::assertSame(404, $problem->status);
        self::assertSame('Not Found', $problem->title);
        self::assertSame('Order #42 does not exist.', $problem->detail);
        self::assertSame('/orders/42', $problem->instance);
        self::assertSame([
            'type' => 'about:blank',
            'title' => 'Not Found',
            'status' => 404,
            'detail' => 'Order #42 does not exist.',
            'instance' => '/orders/42',
        ], $problem->toArray());
    }

    public function testOmitAboutBlankTypeOption(): void
    {
        $problem = Problem::notFound('User not found');

        $array = $problem->toArray(omitAboutBlankType: true);
        self::assertArrayNotHasKey('type', $array);
        self::assertSame('Not Found', $array['title']);
        self::assertSame(404, $array['status']);
    }

    public function testCustomTypeKeepsTypeEvenWhenOmitAboutBlankEnabled(): void
    {
        $problem = Problem::create(
            type: 'https://example.com/probs/out-of-credit',
            status: 403,
            title: 'You do not have enough credit.',
            detail: 'Your current balance is 30, but that costs 50.',
            instance: '/account/12345/msgs/abc',
            extensions: [
                'balance' => 30,
                'accounts' => ['/account/12345', '/account/67890'],
            ],
        );

        self::assertFalse($problem->isAboutBlank());
        $array = $problem->toArray(omitAboutBlankType: true);
        self::assertSame('https://example.com/probs/out-of-credit', $array['type']);
        self::assertSame(30, $array['balance']);
        self::assertSame(['/account/12345', '/account/67890'], $array['accounts']);
    }

    public function testImmutabilityAndWithMethods(): void
    {
        $original = Problem::badRequest('Missing header');
        $modified = $original
            ->withType('https://api.example.com/errors/missing-header')
            ->withStatus(422)
            ->withTitle('Missing Required Header')
            ->withDetail('Header X-Api-Key is required.')
            ->withInstance('/v1/items')
            ->withExtension('header', 'X-Api-Key')
            ->withExtensions(['docs' => 'https://api.example.com/docs', 'retryable' => false]);

        self::assertSame('about:blank', $original->type);
        self::assertSame(400, $original->status);
        self::assertFalse($original->hasExtension('header'));

        self::assertSame('https://api.example.com/errors/missing-header', $modified->type);
        self::assertSame(422, $modified->status);
        self::assertSame('Missing Required Header', $modified->title);
        self::assertSame('Header X-Api-Key is required.', $modified->detail);
        self::assertSame('/v1/items', $modified->instance);
        self::assertTrue($modified->hasExtension('header'));
        self::assertSame('X-Api-Key', $modified->extension('header'));
        self::assertSame('fallback', $modified->extension('missing', 'fallback'));

        $removed = $modified->withoutExtension('header');
        self::assertFalse($removed->hasExtension('header'));
        self::assertTrue($modified->hasExtension('header'));
        self::assertSame($removed, $removed->withoutExtension('nonexistent'));
    }

    public function testConvenienceFactories(): void
    {
        self::assertSame(400, Problem::badRequest()->status);
        self::assertSame(401, Problem::unauthorized()->status);
        self::assertSame(403, Problem::forbidden()->status);
        self::assertSame(404, Problem::notFound()->status);
        self::assertSame(409, Problem::conflict()->status);
        self::assertSame(500, Problem::internalServerError()->status);

        $methodNotAllowed = Problem::methodNotAllowed(['GET', 'POST'], 'DELETE is not allowed.');
        self::assertSame(405, $methodNotAllowed->status);
        self::assertSame(['GET', 'POST'], $methodNotAllowed->extension('allowedMethods'));

        $unprocessable = Problem::unprocessableEntity(
            detail: 'Your request is not valid.',
            errors: [
                FieldError::forPointer('/age', 'must be a positive integer'),
                FieldError::forField('profile.email', 'must be a valid email', 'invalid_email'),
            ],
        );
        self::assertSame(422, $unprocessable->status);
        self::assertSame([
            ['detail' => 'must be a positive integer', 'pointer' => '/age'],
            [
                'detail' => 'must be a valid email',
                'pointer' => '/profile/email',
                'field' => 'profile.email',
                'code' => 'invalid_email',
            ],
        ], $unprocessable->extension('errors'));

        $rateLimited = Problem::tooManyRequests('Slow down', retryAfter: 60);
        self::assertSame(429, $rateLimited->status);
        self::assertSame(60, $rateLimited->extension('retryAfter'));

        $unavailable = Problem::serviceUnavailable('Maintenance', retryAfter: 120);
        self::assertSame(503, $unavailable->status);
        self::assertSame(120, $unavailable->extension('retryAfter'));
    }

    public function testRejectsInvalidStatusAndEmptyTypeAndReservedExtensions(): void
    {
        $this->expectException(InvalidProblemException::class);
        new Problem(type: '');
    }

    public function testRejectsOutOfRangeStatus(): void
    {
        $this->expectException(InvalidProblemException::class);
        new Problem(status: 99);
    }

    public function testRejectsStatusAbove599(): void
    {
        $this->expectException(InvalidProblemException::class);
        new Problem(status: 600);
    }

    public function testRejectsReservedExtensionKey(): void
    {
        $this->expectException(InvalidProblemException::class);
        Problem::badRequest()->withExtension('status', 500);
    }

    public function testRejectsEmptyExtensionKey(): void
    {
        $this->expectException(InvalidProblemException::class);
        Problem::badRequest()->withExtension('', 'value');
    }

    public function testRejectsNegativeRetryAfter(): void
    {
        $this->expectException(InvalidProblemException::class);
        Problem::tooManyRequests(retryAfter: -5);
    }

    public function testFromArrayValidatesTypes(): void
    {
        $problem = Problem::fromArray([
            'status' => 418,
            'detail' => 'Short and stout',
            'custom' => ['a' => 1],
        ]);

        self::assertSame('about:blank', $problem->type);
        self::assertSame(418, $problem->status);
        self::assertSame("I'm a Teapot", $problem->effectiveTitle());
        self::assertSame(['a' => 1], $problem->extension('custom'));
    }

    public function testFromArrayRejectsNonIntegerStatus(): void
    {
        $this->expectException(InvalidProblemException::class);
        Problem::fromArray(['status' => '404']);
    }

    public function testHttpStatusHelpers(): void
    {
        self::assertTrue(HttpStatus::isValid(200));
        self::assertFalse(HttpStatus::isValid(700));
        self::assertTrue(HttpStatus::isError(422));
        self::assertFalse(HttpStatus::isError(204));
        self::assertSame('Unprocessable Content', HttpStatus::reasonPhrase(422));
        self::assertNull(HttpStatus::reasonPhrase(599));
    }
}
