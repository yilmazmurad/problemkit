<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit;

use DOMDocument;
use DOMElement;
use JsonException;
use YilmazMurad\ProblemKit\Exception\InvalidProblemException;

/**
 * Parses RFC 9457 `application/problem+json` and `application/problem+xml` payloads into Problem objects.
 */
final class ProblemParser
{
    public function parse(string $payload, ProblemFormat $format = ProblemFormat::Json): Problem
    {
        return match ($format) {
            ProblemFormat::Json => $this->fromJson($payload),
            ProblemFormat::Xml => $this->fromXml($payload),
        };
    }

    public function fromJson(string $json): Problem
    {
        try {
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidProblemException(
                sprintf('Invalid Problem JSON payload: %s', $e->getMessage()),
                0,
                $e,
            );
        }

        if (!is_array($decoded) || (array_is_list($decoded) && $decoded !== [])) {
            throw new InvalidProblemException('Problem JSON payload must be a JSON object.');
        }

        /** @var array<string, mixed> $decoded */
        return Problem::fromArray($decoded);
    }

    /**
     * Parse an RFC 9457 Appendix A `application/problem+xml` document safely (no external entity loading).
     */
    public function fromXml(string $xml): Problem
    {
        if (trim($xml) === '') {
            throw new InvalidProblemException('Problem XML payload must not be empty.');
        }

        if (preg_match('/<!DOCTYPE\b|<!ENTITY\b/i', $xml) === 1) {
            throw new InvalidProblemException('Problem XML payload must not contain DOCTYPE or ENTITY declarations.');
        }

        $previousErrorHandling = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $dom = new DOMDocument();
            $loaded = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOCDATA);
            if (!$loaded) {
                $error = libxml_get_last_error();
                $message = $error !== false ? trim($error->message) : 'malformed XML';
                throw new InvalidProblemException(sprintf('Invalid Problem XML payload: %s', $message));
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrorHandling);
        }

        $root = $dom->documentElement;
        if (!$root instanceof DOMElement || $root->localName !== 'problem') {
            throw new InvalidProblemException('Problem XML root element must be <problem>.');
        }

        if ($root->namespaceURI !== null && $root->namespaceURI !== '' && $root->namespaceURI !== ProblemSerializer::XML_NAMESPACE) {
            throw new InvalidProblemException(
                sprintf('Unexpected Problem XML namespace "%s", expected "%s".', $root->namespaceURI, ProblemSerializer::XML_NAMESPACE),
            );
        }

        $data = [];
        foreach ($root->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }

            $name = $child->localName;
            if ($name === 'status') {
                $raw = trim($child->textContent);
                if (!ctype_digit($raw)) {
                    throw new InvalidProblemException(sprintf('Problem XML <status> must be an integer, got "%s".', $raw));
                }
                $data['status'] = (int) $raw;
                continue;
            }

            if (in_array($name, ['type', 'title', 'detail', 'instance'], true)) {
                $data[$name] = $child->textContent;
                continue;
            }

            $data[$name] = $this->parseXmlValue($child);
        }

        return Problem::fromArray($data);
    }

    private function parseXmlValue(DOMElement $element): mixed
    {
        $childElements = [];
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $childElements[] = $child;
            }
        }

        if ($childElements === []) {
            return $this->coerceScalar($element->textContent);
        }

        $allItems = true;
        foreach ($childElements as $child) {
            if ($child->localName !== 'i') {
                $allItems = false;
                break;
            }
        }

        if ($allItems) {
            $list = [];
            foreach ($childElements as $item) {
                $list[] = $this->parseXmlValue($item);
            }
            return $list;
        }

        $object = [];
        foreach ($childElements as $child) {
            $object[$child->localName] = $this->parseXmlValue($child);
        }

        return $object;
    }

    private function coerceScalar(string $raw): string|int|float|bool
    {
        if ($raw === 'true') {
            return true;
        }

        if ($raw === 'false') {
            return false;
        }

        if (preg_match('/^-?(?:0|[1-9][0-9]*)$/', $raw) === 1) {
            $int = filter_var($raw, FILTER_VALIDATE_INT);
            if ($int !== false) {
                return $int;
            }
        }

        if (preg_match('/^-?(?:0|[1-9][0-9]*)\.[0-9]+$/', $raw) === 1) {
            return (float) $raw;
        }

        return $raw;
    }
}
