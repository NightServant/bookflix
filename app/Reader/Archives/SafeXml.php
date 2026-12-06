<?php

namespace App\Reader\Archives;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Parses XML that came inside a reader's upload (an EPUB's encryption.xml or package document, a comic's ComicInfo.xml, a FictionBook's
 * description). A document type declaration is refused before parsing, so no entity, internal or external, is ever declared or expanded;
 * the network is off and entities are never substituted (no `LIBXML_NOENT`). Null when the text is not well-formed XML.
 */
final class SafeXml
{
    public const MAX_BYTES = 1048576;

    public static function load(string $xml): ?DOMDocument
    {
        if ($xml === '' || strlen($xml) > self::MAX_BYTES || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            return null;
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        return $loaded && $document->documentElement !== null ? $document : null;
    }

    /**
     * The elements an XPath expression finds (attributes, text and anything else left out); empty when the expression fails.
     *
     * @return list<DOMElement>
     */
    public static function elements(DOMXPath $xpath, string $expression, ?DOMNode $context = null): array
    {
        $nodes = $xpath->query($expression, $context);

        if ($nodes === false) {
            return [];
        }

        $elements = [];

        foreach ($nodes as $node) {
            if ($node instanceof DOMElement) {
                $elements[] = $node;
            }
        }

        return $elements;
    }
}
