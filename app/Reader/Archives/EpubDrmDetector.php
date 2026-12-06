<?php

namespace App\Reader\Archives;

use DOMXPath;
use ZipArchive;

/**
 * Whether an EPUB is copy-protected, judged from `META-INF/encryption.xml` (OCF). Font obfuscation (the IDPF and Adobe algorithms) only
 * scrambles embedded fonts and is not protection; any other encryption method, an encrypted entry that names no method, or an
 * encryption.xml that cannot be read or parsed counts as protected (it fails closed, P7-R11). No encryption.xml means not protected.
 */
class EpubDrmDetector
{
    public const OBFUSCATION = ['http://www.idpf.org/2008/embedding', 'http://ns.adobe.com/pdf/enc#RC'];

    private const ENTRY = 'META-INF/encryption.xml';

    public function __construct(private readonly ZipGuard $guard) {}

    public function isProtected(string $path): bool
    {
        try {
            $entry = $this->guard->inspect($path)->find(self::ENTRY);

            if ($entry === null) {
                return false;
            }

            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::RDONLY) !== true) {
                return true;
            }

            try {
                $xml = $this->guard->readEntry($zip, $entry->index, SafeXml::MAX_BYTES);
            } finally {
                $zip->close();
            }
        } catch (UnsafeArchive) {
            return true;
        }

        $document = SafeXml::load($xml);

        if ($document === null) {
            return true;
        }

        $xpath = new DOMXPath($document);

        foreach (SafeXml::elements($xpath, "//*[local-name()='EncryptedData']") as $data) {
            $method = SafeXml::elements($xpath, "*[local-name()='EncryptionMethod']", $data)[0] ?? null;
            $algorithm = $method === null ? '' : trim($method->getAttribute('Algorithm'));

            if (! in_array($algorithm, self::OBFUSCATION, true)) {
                return true;
            }
        }

        return false;
    }
}
