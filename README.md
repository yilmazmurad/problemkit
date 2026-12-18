> **Language:** **English** | [Türkçe](README.tr.md)

# ProblemKit

[![CI](https://github.com/yilmazmurad/problemkit/actions/workflows/ci.yml/badge.svg)](https://github.com/yilmazmurad/problemkit/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)

**RFC 9457 Problem Details for HTTP APIs** (obsoleting RFC 7807) in modern PHP 8.3+.

ProblemKit provides an immutable `Problem` value object, bidirectional `application/problem+json` and `application/problem+xml` serialization/parsing, structured validation errors, `Accept` content negotiation, safe exception mapping, and framework-agnostic PSR-7 / PSR-15 HTTP integration.

## Features

- **Immutable `Problem` value object** — strict RFC 9457 standard members (`type`, `status`, `title`, `detail`, `instance`), arbitrary extension members, automatic `about:blank` reason phrases, and fluent `with*` modifiers.
- **Built-in HTTP factories** — `badRequest`, `unauthorized`, `forbidden`, `notFound`, `methodNotAllowed`, `conflict`, `unprocessableEntity`, `tooManyRequests`, `internalServerError`, `serviceUnavailable`.
- **Structured validation errors** — `FieldError` with RFC 6901 JSON Pointer escaping (`FieldError::forField()` & `FieldError::forPointer()`).
- **JSON & XML serialization and parsing** — full `application/problem+json` and RFC 9457 Appendix A `application/problem+xml` (`urn:ietf:rfc:7807`) support with XXE/DOCTYPE protection.
- **`Accept` content negotiation** — q-value and specificity-aware negotiation between `application/problem+json` and `application/problem+xml`.
- **Safe `ExceptionMapper`** — maps `ProblemConvertible` and registered exception classes to `Problem` objects; hides internal exception details in production and attaches sanitized debug info only when `debug: true`.
- **PSR-7 & PSR-15 integration** — `ProblemResponseFactory` (automatically sets `Content-Type`, `Vary: Accept`, `Content-Language`, `Retry-After`, and `Allow`) and `ProblemDetailsMiddleware`.
- **Zero framework lock-in** — depends only on PSR HTTP interfaces (`psr/http-message`, `psr/http-factory`, `psr/http-server-middleware`) and PHP's built-in extensions.

## Requirements

- PHP 8.3 or 8.4
- Extensions: `json`, `dom`, `libxml`

## Installation

Install directly from GitHub via Composer (add the VCS repository to your `composer.json`):

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/yilmazmurad/problemkit"
        }
    ],
    "require": {
        "yilmazmurad/problemkit": "^1.0"
    }
}
```

Then run:

```bash
composer update yilmazmurad/problemkit
```

## Usage

### Creating Problem Objects

```php
<?php

use YilmazMurad\ProblemKit\FieldError;
use YilmazMurad\ProblemKit\Problem;
use YilmazMurad\ProblemKit\ProblemSerializer;

// Custom problem type with extension members (RFC 9457 §3.1)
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

$serializer = new ProblemSerializer();
echo $serializer->toJson($problem, pretty: true);
echo $serializer->toXml($problem, pretty: true);

// Structured 422 validation errors
$validationProblem = Problem::unprocessableEntity(
    detail: 'Your request parameters did not validate.',
    errors: [
        FieldError::forPointer('/age', 'must be a positive integer'),
        FieldError::forField('profile.email', 'must be a valid email address', 'invalid_email'),
    ],
);
```

### Parsing JSON & XML Responses

```php
<?php

use YilmazMurad\ProblemKit\ProblemParser;

$parser = new ProblemParser();

$fromJson = $parser->fromJson($jsonBody);
$fromXml  = $parser->fromXml($xmlBody);
```

### PSR-15 Middleware & Exception Mapping

```php
<?php

use Nyholm\Psr7\Factory\Psr17Factory;
use YilmazMurad\ProblemKit\ExceptionMapper;
use YilmazMurad\ProblemKit\Http\ProblemDetailsMiddleware;
use YilmazMurad\ProblemKit\Http\ProblemResponseFactory;
use YilmazMurad\ProblemKit\Problem;

$psr17 = new Psr17Factory();

$mapper = (new ExceptionMapper(
    debug: false,
    defaultDetail: 'An unexpected error occurred.',
))->register(
    DomainException::class,
    static fn (DomainException $e): Problem => Problem::unprocessableEntity($e->getMessage()),
);

$middleware = new ProblemDetailsMiddleware(
    responseFactory: new ProblemResponseFactory($psr17, $psr17, contentLanguage: 'en'),
    exceptionMapper: $mapper,
    onError: static function (Throwable $e, $request, Problem $problem): void {
        // Log $e with your PSR-3 logger
    },
);
```

Any exception implementing `ProblemConvertible` (including the built-in `ProblemException`) is converted directly to its `Problem` representation.

## Running Tests & Static Analysis

```bash
composer install
composer test     # PHPUnit
composer analyse  # PHPStan (level max + strict-rules)
composer check    # Both PHPStan and PHPUnit
```

## License

MIT — see [LICENSE](LICENSE).
