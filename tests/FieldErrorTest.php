<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit\Tests;

use PHPUnit\Framework\TestCase;
use YilmazMurad\ProblemKit\Exception\InvalidProblemException;
use YilmazMurad\ProblemKit\FieldError;

final class FieldErrorTest extends TestCase
{
    public function testForFieldEscapesJsonPointerSegments(): void
    {
        $error = FieldError::forField('a/b.c~d', 'invalid value', 'bad_format');

        self::assertSame('/a~1b/c~0d', $error->pointer);
        self::assertSame('a/b.c~d', $error->field);
        self::assertSame('invalid value', $error->detail);
        self::assertSame('bad_format', $error->code);
        self::assertSame([
            'detail' => 'invalid value',
            'pointer' => '/a~1b/c~0d',
            'field' => 'a/b.c~d',
            'code' => 'bad_format',
        ], $error->jsonSerialize());
    }

    public function testFromArrayRoundTrip(): void
    {
        $error = FieldError::fromArray([
            'detail' => 'must be green or red',
            'pointer' => '/profile/color',
            'code' => 'enum',
        ]);

        self::assertSame('/profile/color', $error->pointer);
        self::assertSame('must be green or red', $error->detail);
        self::assertSame('enum', $error->code);
        self::assertNull($error->field);
    }

    public function testRejectsInvalidPointer(): void
    {
        $this->expectException(InvalidProblemException::class);
        FieldError::forPointer('age', 'must be positive');
    }

    public function testRejectsEmptyDetail(): void
    {
        $this->expectException(InvalidProblemException::class);
        new FieldError(detail: '');
    }

    public function testRejectsEmptyField(): void
    {
        $this->expectException(InvalidProblemException::class);
        FieldError::forField('', 'required');
    }
}
