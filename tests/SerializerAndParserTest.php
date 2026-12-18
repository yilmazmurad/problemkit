<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit\Tests;

use PHPUnit\Framework\TestCase;
use YilmazMurad\ProblemKit\Exception\InvalidProblemException;
use YilmazMurad\ProblemKit\FieldError;
use YilmazMurad\ProblemKit\Problem;
use YilmazMurad\ProblemKit\ProblemFormat;
use YilmazMurad\ProblemKit\ProblemParser;
use YilmazMurad\ProblemKit\ProblemSerializer;

final class SerializerAndParserTest extends TestCase
{
    private ProblemSerializer $serializer;
    private ProblemParser $parser;

    protected function setUp(): void
    {
        $this->serializer = new ProblemSerializer();
        $this->parser = new ProblemParser();
    }

    public function testRfc9457OutOfCreditJsonRoundTrip(): void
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

        $json = $this->serializer->toJson($problem, pretty: true);
        self::assertStringContainsString('"https://example.com/probs/out-of-credit"', $json);

        $parsed = $this->parser->fromJson($json);
        self::assertSame($problem->type, $parsed->type);
        self::assertSame($problem->status, $parsed->status);
        self::assertSame($problem->title, $parsed->title);
        self::assertSame($problem->detail, $parsed->detail);
        self::assertSame($problem->instance, $parsed->instance);
        self::assertSame(30, $parsed->extension('balance'));
        self::assertSame(['/account/12345', '/account/67890'], $parsed->extension('accounts'));
    }

    public function testRfc9457ValidationErrorsJsonRoundTrip(): void
    {
        $problem = Problem::unprocessableEntity(
            detail: 'Your request is not valid.',
            errors: [
                FieldError::forPointer('/age', 'must be a positive integer'),
                FieldError::forPointer('/color', "must be 'green', 'red' or 'blue'"),
            ],
        )->withType('https://example.net/validation-error');

        $json = $this->serializer->serialize($problem, ProblemFormat::Json);
        $parsed = $this->parser->parse($json, ProblemFormat::Json);

        self::assertSame('https://example.net/validation-error', $parsed->type);
        self::assertSame(422, $parsed->status);
        self::assertSame([
            ['detail' => 'must be a positive integer', 'pointer' => '/age'],
            ['detail' => "must be 'green', 'red' or 'blue'", 'pointer' => '/color'],
        ], $parsed->extension('errors'));
    }

    public function testRfc9457AppendixAXmlRoundTrip(): void
    {
        $problem = Problem::create(
            type: 'https://example.com/probs/out-of-credit',
            status: 403,
            title: 'You do not have enough credit.',
            detail: 'Your current balance is 30, but that costs 50.',
            instance: '/account/12345/msgs/abc',
            extensions: [
                'balance' => 30,
                'retryable' => false,
                'rate' => 1.5,
                'accounts' => ['/account/12345', '/account/67890'],
                'meta' => ['region' => 'eu-west-1', 'attempt' => 2],
            ],
        );

        $xml = $this->serializer->toXml($problem, pretty: true);
        self::assertStringContainsString('xmlns="urn:ietf:rfc:7807"', $xml);
        self::assertStringContainsString('<i>/account/12345</i>', $xml);

        $parsed = $this->parser->fromXml($xml);
        self::assertSame($problem->type, $parsed->type);
        self::assertSame($problem->status, $parsed->status);
        self::assertSame($problem->title, $parsed->title);
        self::assertSame($problem->detail, $parsed->detail);
        self::assertSame($problem->instance, $parsed->instance);
        self::assertSame(30, $parsed->extension('balance'));
        self::assertFalse($parsed->extension('retryable'));
        self::assertSame(1.5, $parsed->extension('rate'));
        self::assertSame(['/account/12345', '/account/67890'], $parsed->extension('accounts'));
        self::assertSame(['region' => 'eu-west-1', 'attempt' => 2], $parsed->extension('meta'));
    }

    public function testJsonParserDefaultsMissingTypeToAboutBlank(): void
    {
        $parsed = $this->parser->fromJson('{"title":"Not Found","status":404}');

        self::assertSame('about:blank', $parsed->type);
        self::assertSame(404, $parsed->status);
        self::assertSame('Not Found', $parsed->title);
    }

    public function testJsonParserRejectsNonObjectPayload(): void
    {
        $this->expectException(InvalidProblemException::class);
        $this->parser->fromJson('[1, 2, 3]');
    }

    public function testJsonParserRejectsMalformedJson(): void
    {
        $this->expectException(InvalidProblemException::class);
        $this->parser->fromJson('{invalid');
    }

    public function testXmlParserBlocksXxeDoctype(): void
    {
        $xxe = '<?xml version="1.0"?><!DOCTYPE problem [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><problem xmlns="urn:ietf:rfc:7807"><title>&xxe;</title></problem>';

        $this->expectException(InvalidProblemException::class);
        $this->parser->fromXml($xxe);
    }

    public function testXmlParserRejectsWrongRootElement(): void
    {
        $this->expectException(InvalidProblemException::class);
        $this->parser->fromXml('<error xmlns="urn:ietf:rfc:7807"><title>Oops</title></error>');
    }

    public function testXmlParserRejectsWrongNamespace(): void
    {
        $this->expectException(InvalidProblemException::class);
        $this->parser->fromXml('<problem xmlns="urn:example:other"><title>Oops</title></problem>');
    }

    public function testXmlSerializerRejectsInvalidXmlElementName(): void
    {
        $problem = Problem::badRequest()->withExtension('123-bad', 'value');

        $this->expectException(InvalidProblemException::class);
        $this->serializer->toXml($problem);
    }
}
