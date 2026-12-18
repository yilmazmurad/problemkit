<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit;

use JsonSerializable;
use YilmazMurad\ProblemKit\Exception\InvalidProblemException;

/**
 * Immutable RFC 9457 Problem Details object.
 *
 * @see https://www.rfc-editor.org/rfc/rfc9457
 */
final readonly class Problem implements JsonSerializable
{
    public const string ABOUT_BLANK = 'about:blank';

    /** @var list<string> */
    public const array STANDARD_MEMBERS = ['type', 'status', 'title', 'detail', 'instance'];

    /**
     * @param array<string, mixed> $extensions
     */
    public function __construct(
        public string $type = self::ABOUT_BLANK,
        public ?int $status = null,
        public ?string $title = null,
        public ?string $detail = null,
        public ?string $instance = null,
        public array $extensions = [],
    ) {
        if ($type === '') {
            throw new InvalidProblemException('Problem "type" must be a non-empty URI reference.');
        }

        if ($status !== null && !HttpStatus::isValid($status)) {
            throw new InvalidProblemException(
                sprintf('Problem "status" must be a valid HTTP status code between 100 and 599, got %d.', $status),
            );
        }

        foreach (array_keys($extensions) as $key) {
            self::assertValidExtensionKey($key);
        }
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public static function create(
        string $type = self::ABOUT_BLANK,
        ?int $status = null,
        ?string $title = null,
        ?string $detail = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        return new self(
            type: $type,
            status: $status,
            title: $title,
            detail: $detail,
            instance: $instance,
            extensions: $extensions,
        );
    }

    /**
     * Create an `about:blank` Problem from an HTTP status code, automatically filling the standard reason phrase.
     *
     * @param array<string, mixed> $extensions
     */
    public static function fromStatus(
        int $status,
        ?string $detail = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        return new self(
            type: self::ABOUT_BLANK,
            status: $status,
            title: HttpStatus::reasonPhrase($status),
            detail: $detail,
            instance: $instance,
            extensions: $extensions,
        );
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public static function badRequest(
        ?string $detail = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        return self::fromStatus(400, $detail, $instance, $extensions);
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public static function unauthorized(
        ?string $detail = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        return self::fromStatus(401, $detail, $instance, $extensions);
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public static function forbidden(
        ?string $detail = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        return self::fromStatus(403, $detail, $instance, $extensions);
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public static function notFound(
        ?string $detail = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        return self::fromStatus(404, $detail, $instance, $extensions);
    }

    /**
     * @param list<string> $allowedMethods
     * @param array<string, mixed> $extensions
     */
    public static function methodNotAllowed(
        array $allowedMethods = [],
        ?string $detail = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        if ($allowedMethods !== []) {
            $extensions['allowedMethods'] = $allowedMethods;
        }

        return self::fromStatus(405, $detail, $instance, $extensions);
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public static function conflict(
        ?string $detail = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        return self::fromStatus(409, $detail, $instance, $extensions);
    }

    /**
     * @param list<FieldError> $errors
     * @param array<string, mixed> $extensions
     */
    public static function unprocessableEntity(
        ?string $detail = null,
        array $errors = [],
        ?string $instance = null,
        array $extensions = [],
    ): self {
        if ($errors !== []) {
            $extensions['errors'] = array_map(
                static fn (FieldError $error): array => $error->toArray(),
                $errors,
            );
        }

        return self::fromStatus(422, $detail, $instance, $extensions);
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public static function tooManyRequests(
        ?string $detail = null,
        ?int $retryAfter = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        if ($retryAfter !== null) {
            if ($retryAfter < 0) {
                throw new InvalidProblemException('retryAfter must be a non-negative integer.');
            }
            $extensions['retryAfter'] = $retryAfter;
        }

        return self::fromStatus(429, $detail, $instance, $extensions);
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public static function internalServerError(
        ?string $detail = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        return self::fromStatus(500, $detail, $instance, $extensions);
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public static function serviceUnavailable(
        ?string $detail = null,
        ?int $retryAfter = null,
        ?string $instance = null,
        array $extensions = [],
    ): self {
        if ($retryAfter !== null) {
            if ($retryAfter < 0) {
                throw new InvalidProblemException('retryAfter must be a non-negative integer.');
            }
            $extensions['retryAfter'] = $retryAfter;
        }

        return self::fromStatus(503, $detail, $instance, $extensions);
    }

    /**
     * Hydrate a Problem from a decoded associative array (RFC 9457 §3.1).
     *
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $type = self::ABOUT_BLANK;
        if (array_key_exists('type', $data)) {
            if (!is_string($data['type']) || $data['type'] === '') {
                throw new InvalidProblemException('Problem "type" must be a non-empty string.');
            }
            $type = $data['type'];
        }

        $status = null;
        if (array_key_exists('status', $data) && $data['status'] !== null) {
            if (!is_int($data['status'])) {
                throw new InvalidProblemException('Problem "status" must be an integer.');
            }
            $status = $data['status'];
        }

        $title = null;
        if (array_key_exists('title', $data) && $data['title'] !== null) {
            if (!is_string($data['title'])) {
                throw new InvalidProblemException('Problem "title" must be a string.');
            }
            $title = $data['title'];
        }

        $detail = null;
        if (array_key_exists('detail', $data) && $data['detail'] !== null) {
            if (!is_string($data['detail'])) {
                throw new InvalidProblemException('Problem "detail" must be a string.');
            }
            $detail = $data['detail'];
        }

        $instance = null;
        if (array_key_exists('instance', $data) && $data['instance'] !== null) {
            if (!is_string($data['instance'])) {
                throw new InvalidProblemException('Problem "instance" must be a string.');
            }
            $instance = $data['instance'];
        }

        $extensions = [];
        foreach ($data as $key => $value) {
            if (in_array($key, self::STANDARD_MEMBERS, true)) {
                continue;
            }
            $extensions[$key] = $value;
        }

        return new self(
            type: $type,
            status: $status,
            title: $title,
            detail: $detail,
            instance: $instance,
            extensions: $extensions,
        );
    }

    public function isAboutBlank(): bool
    {
        return $this->type === self::ABOUT_BLANK;
    }

    /**
     * Returns the explicit title, or the standard HTTP reason phrase when `type` is `about:blank`.
     */
    public function effectiveTitle(): string
    {
        if ($this->title !== null && $this->title !== '') {
            return $this->title;
        }

        if ($this->status !== null) {
            $phrase = HttpStatus::reasonPhrase($this->status);
            if ($phrase !== null) {
                return $phrase;
            }
        }

        return 'Error';
    }

    public function effectiveStatus(int $fallback = 500): int
    {
        return $this->status ?? $fallback;
    }

    public function hasExtension(string $key): bool
    {
        return array_key_exists($key, $this->extensions);
    }

    public function extension(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->extensions) ? $this->extensions[$key] : $default;
    }

    public function withType(string $type): self
    {
        return new self($type, $this->status, $this->title, $this->detail, $this->instance, $this->extensions);
    }

    public function withStatus(?int $status): self
    {
        return new self($this->type, $status, $this->title, $this->detail, $this->instance, $this->extensions);
    }

    public function withTitle(?string $title): self
    {
        return new self($this->type, $this->status, $title, $this->detail, $this->instance, $this->extensions);
    }

    public function withDetail(?string $detail): self
    {
        return new self($this->type, $this->status, $this->title, $detail, $this->instance, $this->extensions);
    }

    public function withInstance(?string $instance): self
    {
        return new self($this->type, $this->status, $this->title, $this->detail, $instance, $this->extensions);
    }

    public function withExtension(string $key, mixed $value): self
    {
        self::assertValidExtensionKey($key);
        $extensions = $this->extensions;
        $extensions[$key] = $value;

        return new self($this->type, $this->status, $this->title, $this->detail, $this->instance, $extensions);
    }

    /**
     * @param array<string, mixed> $extensions
     */
    public function withExtensions(array $extensions): self
    {
        $merged = $this->extensions;
        foreach ($extensions as $key => $value) {
            self::assertValidExtensionKey($key);
            $merged[$key] = $value;
        }

        return new self($this->type, $this->status, $this->title, $this->detail, $this->instance, $merged);
    }

    public function withoutExtension(string $key): self
    {
        if (!array_key_exists($key, $this->extensions)) {
            return $this;
        }

        $extensions = $this->extensions;
        unset($extensions[$key]);

        return new self($this->type, $this->status, $this->title, $this->detail, $this->instance, $extensions);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(bool $omitAboutBlankType = false): array
    {
        $result = [];

        if (!$omitAboutBlankType || !$this->isAboutBlank()) {
            $result['type'] = $this->type;
        }

        $title = $this->title;
        if ($title === null && $this->isAboutBlank() && $this->status !== null) {
            $title = HttpStatus::reasonPhrase($this->status);
        }

        if ($title !== null) {
            $result['title'] = $title;
        }

        if ($this->status !== null) {
            $result['status'] = $this->status;
        }

        if ($this->detail !== null) {
            $result['detail'] = $this->detail;
        }

        if ($this->instance !== null) {
            $result['instance'] = $this->instance;
        }

        foreach ($this->extensions as $key => $value) {
            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private static function assertValidExtensionKey(string $key): void
    {
        if ($key === '') {
            throw new InvalidProblemException('Extension member name must not be empty.');
        }

        if (in_array($key, self::STANDARD_MEMBERS, true)) {
            throw new InvalidProblemException(
                sprintf('Extension member name "%s" conflicts with a standard RFC 9457 member.', $key),
            );
        }
    }
}
