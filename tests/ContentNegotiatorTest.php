<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit\Tests;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use YilmazMurad\ProblemKit\ContentNegotiator;
use YilmazMurad\ProblemKit\ProblemFormat;

final class ContentNegotiatorTest extends TestCase
{
    #[DataProvider('acceptHeaderProvider')]
    public function testNegotiation(string $accept, ProblemFormat $expected): void
    {
        $negotiator = new ContentNegotiator();
        self::assertSame($expected, $negotiator->negotiate($accept));
    }

    /**
     * @return iterable<string, array{string, ProblemFormat}>
     */
    public static function acceptHeaderProvider(): iterable
    {
        yield 'empty header defaults to json' => ['', ProblemFormat::Json];
        yield 'explicit problem json' => ['application/problem+json', ProblemFormat::Json];
        yield 'explicit problem xml' => ['application/problem+xml', ProblemFormat::Xml];
        yield 'generic xml' => ['application/xml', ProblemFormat::Xml];
        yield 'text xml' => ['text/xml', ProblemFormat::Xml];
        yield 'xml higher q than json' => ['application/json;q=0.5, application/xml;q=0.9', ProblemFormat::Xml];
        yield 'json higher q than xml' => ['application/xml;q=0.5, application/json;q=0.8', ProblemFormat::Json];
        yield 'more specific problem+xml beats generic json on equal q' => ['application/json, application/problem+xml', ProblemFormat::Xml];
        yield 'more specific problem+json beats generic xml on equal q' => ['application/xml, application/problem+json', ProblemFormat::Json];
        yield 'json excluded via q=0' => ['application/json;q=0, application/xml;q=0.5', ProblemFormat::Xml];
        yield 'browser accept with xml and wildcard prefers xml' => ['text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', ProblemFormat::Xml];
        yield 'wildcard defaults to json' => ['*/*', ProblemFormat::Json];
        yield 'unmatched media type falls back to default' => ['image/png', ProblemFormat::Json];
    }

    public function testCustomDefaultFormat(): void
    {
        $negotiator = new ContentNegotiator(default: ProblemFormat::Xml);

        self::assertSame(ProblemFormat::Xml, $negotiator->negotiate(''));
        self::assertSame(ProblemFormat::Xml, $negotiator->negotiate('*/*'));
        self::assertSame(ProblemFormat::Json, $negotiator->negotiate('application/problem+json'));
    }
}
