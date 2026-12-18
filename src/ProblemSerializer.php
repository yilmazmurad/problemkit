<?php

declare(strict_types=1);

namespace YilmazMurad\ProblemKit;

use DOMDocument;
use DOMElement;
use JsonException;
use JsonSerializable;
use YilmazMurad\ProblemKit\Exception\InvalidProblemException;

/**
 * Serializes RFC 9457 Problem objects into `application/problem+json` or `application/problem+xml`.
 */
final class ProblemSerializer
{
    /**
     * RFC 9457 Appendix A retains the `urn:ietf:rfc:7807` XML namespace for backwards compatibility.
     */
    public const string XML_NAMESPACE = 'urn:ietf:rfc:7807';

    public function serialize(
        Problem $problem,
        ProblemFormat $format = ProblemFormat::Json,
        bool $pretty = false,
        bool $omitAboutBlankType = false,
    ): string {
        return match ($format) {
            ProblemFormat::Json => $this->toJson($problem, $pretty, $omitAboutBlankType),
            ProblemFormat::Xml => $this->toXml($problem, $pretty, $omitAboutBlankType),
        };
    }

    public function toJson(
        Problem $problem,
        bool $pretty = false,
        bool $omitAboutBlankType = false,
    ): string {
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
        if ($pretty) {
            $flags |= JSON_PRETTY_PRINT;
        }

        try {
            return json_encode($problem->toArray($omitAboutBlankType), $flags);
        } catch (JsonException $e) {
            throw new InvalidProblemException(
                sprintf('Failed to encode Problem as JSON: %s', $e->getMessage()),
                0,
                $e,
            );
        }
    }

    /**
     * Serialize a Problem to RFC 9457 Appendix A `application/problem+xml`.
     */
    public function toXml(
        Problem $problem,
        bool $pretty = false,
        bool $omitAboutBlankType = false,
    ): string {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = $pretty;

        $root = $dom->createElementNS(self::XML_NAMESPACE, 'problem');
        $dom->appendChild($root);

        $data = $problem->toArray($omitAboutBlankType);
        foreach ($data as $key => $value) {
            $this->appendXmlMember($dom, $root, $key, $value);
        }

        $xml = $dom->saveXML();
        if ($xml === false) {
            throw new InvalidProblemException('Failed to serialize Problem as XML.');
        }

        return $xml;
    }

    private function appendXmlMember(DOMDocument $dom, DOMElement $parent, string $name, mixed $value): void
    {
        if (!self::isValidXmlName($name)) {
            throw new InvalidProblemException(
                sprintf('Extension member name "%s" is not a valid XML element name.', $name),
            );
        }

        if ($value instanceof JsonSerializable) {
            $value = $value->jsonSerialize();
        }

        $element = $dom->createElementNS(self::XML_NAMESPACE, $name);

        if (is_array($value)) {
            if (array_is_list($value)) {
                foreach ($value as $item) {
                    $this->appendXmlMember($dom, $element, 'i', $item);
                }
            } else {
                foreach ($value as $childKey => $childValue) {
                    $this->appendXmlMember($dom, $element, (string) $childKey, $childValue);
                }
            }
        } elseif (is_bool($value)) {
            $element->appendChild($dom->createTextNode($value ? 'true' : 'false'));
        } elseif (is_int($value) || is_float($value)) {
            $element->appendChild($dom->createTextNode((string) $value));
        } elseif (is_string($value)) {
            $element->appendChild($dom->createTextNode($value));
        } elseif ($value !== null) {
            throw new InvalidProblemException(
                sprintf('Unsupported value type "%s" for XML member "%s".', get_debug_type($value), $name),
            );
        }

        $parent->appendChild($element);
    }

    private static function isValidXmlName(string $name): bool
    {
        return preg_match('/^[A-Za-z_][A-Za-z0-9._-]*$/', $name) === 1
            && !str_starts_with(strtolower($name), 'xml');
    }
}
