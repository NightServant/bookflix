<?php

namespace App\Catalog\Providers\Gutenberg;

use App\Reader\ContentFetchRefused;
use SimpleXMLElement;

/**
 * Project Gutenberg's own record of one book (its RDF file), which says whether the book is public domain in the USA. A few Gutenberg books are
 * still under copyright (P9-R7), so both the reader's download and the harvester read it before any file is fetched.
 */
final class GutenbergRights
{
    /**
     * The record on Gutenberg's official mirror: its robot policy keeps automated requests off www.gutenberg.org.
     */
    public static function url(string $id): string
    {
        return config()->string('bookflix.providers.gutenberg.mirror')."/cache/epub/{$id}/pg{$id}.rdf";
    }

    /**
     * The `dcterms:rights` texts of an RDF record. The parser never loads external entities or the network.
     *
     * @return list<string>
     *
     * @throws ContentFetchRefused
     */
    public static function parse(string $rdf): array
    {
        $previous = libxml_use_internal_errors(true);

        try {
            $xml = simplexml_load_string($rdf, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if ($xml === false) {
            throw new ContentFetchRefused(__('Project Gutenberg\'s record of this book could not be read.'));
        }

        $xml->registerXPathNamespace('dcterms', 'http://purl.org/dc/terms/');
        $found = $xml->xpath('//dcterms:rights') ?: [];

        return array_values(array_map(fn ($node) => trim((string) $node), $found));
    }
}
