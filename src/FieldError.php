<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit;

use JsonSerializable;
use YilmazMurad\ProblemKit\Exception\InvalidProblemException;

/**
 * Structured field validation error item following RFC 9457 §3.1's `errors` extension convention.
 */
final readonly class FieldError implements JsonSerializable
{
    public function __construct(
        public string $detail,
        public ?string $pointer = null,
        public ?string $field = null,
        public ?string $code = null,
    ) {
        if ($detail === '') {
            throw new InvalidProblemException('FieldError detail must not be empty.');
        }

        if ($pointer !== null && $pointer !== '' && !str_starts_with($pointer, '/')) {
            throw new InvalidProblemException(
                sprintf('FieldError pointer must be a valid RFC 6901 JSON Pointer starting with "/": %s', $pointer),
            );
        }
    }

    /**
     * Create a FieldError targeting an RFC 6901 JSON Pointer (e.g. "/items/0/price").
     */
    public static function forPointer(string $pointer, string $detail, ?string $code = null): self
    {
        return new self(detail: $detail, pointer: $pointer, code: $code);
    }

    /**
     * Create a FieldError from a dot-separated or single field name, auto-generating its JSON Pointer.
     */
    public static function forField(string $field, string $detail, ?string $code = null): self
    {
        if ($field === '') {
            throw new InvalidProblemException('FieldError field name must not be empty.');
        }

        $segments = explode('.', $field);
        $escaped = array_map(
            static fn (string $segment): string => str_replace(['~', '/'], ['~0', '~1'], $segment),
            $segments,
        );

        return new self(
            detail: $detail,
            pointer: '/' . implode('/', $escaped),
            field: $field,
            code: $code,
        );
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        if (!isset($data['detail']) || !is_string($data['detail'])) {
            throw new InvalidProblemException('FieldError requires a string "detail" member.');
        }

        $pointer = null;
        if (array_key_exists('pointer', $data) && $data['pointer'] !== null) {
            if (!is_string($data['pointer'])) {
                throw new InvalidProblemException('FieldError "pointer" must be a string.');
            }
            $pointer = $data['pointer'];
        }

        $field = null;
        if (array_key_exists('field', $data) && $data['field'] !== null) {
            if (!is_string($data['field'])) {
                throw new InvalidProblemException('FieldError "field" must be a string.');
            }
            $field = $data['field'];
        }

        $code = null;
        if (array_key_exists('code', $data) && $data['code'] !== null) {
            if (!is_string($data['code'])) {
                throw new InvalidProblemException('FieldError "code" must be a string.');
            }
            $code = $data['code'];
        }

        return new self(
            detail: $data['detail'],
            pointer: $pointer,
            field: $field,
            code: $code,
        );
    }

    /**
     * @return array<string, string>
     */
    public function toArray(): array
    {
        $result = ['detail' => $this->detail];

        if ($this->pointer !== null) {
            $result['pointer'] = $this->pointer;
        }

        if ($this->field !== null) {
            $result['field'] = $this->field;
        }

        if ($this->code !== null) {
            $result['code'] = $this->code;
        }

        return $result;
    }

    /**
     * @return array<string, string>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
