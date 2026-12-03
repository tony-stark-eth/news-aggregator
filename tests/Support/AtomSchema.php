<?php

declare(strict_types=1);

namespace App\Tests\Support;

/**
 * Validates an Atom document against the RFC 4287 schema (tests/Support/Schema/atom.rng) and the two Schematron
 * rules of that schema that libxml2 skips: every entry needs an alternate link (or content) and an author (or the
 * feed one).
 */
final class AtomSchema
{
    /**
     * @return list<string> the violations, empty for a valid document
     */
    public static function violations(string $xml): array
    {
        if ($xml === '') {
            return ['Empty document.'];
        }

        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();

        try {
            $document = new \DOMDocument();
            if (! $document->loadXML($xml) || ! $document->relaxNGValidate(__DIR__ . '/Schema/atom.rng')) {
                return array_map(static fn (\LibXMLError $error): string => trim($error->message), libxml_get_errors());
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('a', 'http://www.w3.org/2005/Atom');
        $violations = [];
        if (self::count($xpath, '//a:entry[not(a:link[@rel="alternate"] or a:link[not(@rel)] or a:content)]') > 0) {
            $violations[] = 'An atom:entry must have an alternate link or an atom:content.';
        }

        if (self::count($xpath, '/a:feed[not(a:author)]/a:entry[not(a:author)]') > 0) {
            $violations[] = 'An atom:entry must have an atom:author if its feed does not.';
        }

        return $violations;
    }

    private static function count(\DOMXPath $xpath, string $query): int
    {
        $nodes = $xpath->query($query);

        return $nodes instanceof \DOMNodeList ? $nodes->length : 0;
    }
}
