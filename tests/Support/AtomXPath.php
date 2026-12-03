<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Shared\Feed\AtomDocument;
use PHPUnit\Framework\Assert;

/**
 * XPath reading of the Atom feeds in tests: prefix `a` for Atom, `na` for the extension namespace.
 */
trait AtomXPath
{
    private function xpath(string $xml): \DOMXPath
    {
        Assert::assertNotSame('', $xml);
        $document = new \DOMDocument();
        Assert::assertTrue($document->loadXML($xml));
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('a', AtomDocument::NAMESPACE);
        $xpath->registerNamespace('na', AtomDocument::EXTENSION_NAMESPACE);

        return $xpath;
    }

    private function value(\DOMXPath $xpath, string $query): ?string
    {
        return $this->values($xpath, $query)[0] ?? null;
    }

    /**
     * @return list<string>
     */
    private function values(\DOMXPath $xpath, string $query): array
    {
        $nodes = $xpath->query($query);
        Assert::assertInstanceOf(\DOMNodeList::class, $nodes);
        $values = [];
        foreach ($nodes as $node) {
            $values[] = $node->nodeValue ?? '';
        }

        return $values;
    }
}
