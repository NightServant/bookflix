<?php

use App\Reader\Archives\EpubDrmDetector;

/*
 * Copy protection in an EPUB (Task 7.7, P7-R11), read from META-INF/encryption.xml: font obfuscation is not protection, anything else is, and
 * an encryption.xml that cannot be parsed counts as protected.
 */

function drmProtected(string $bytes): bool
{
    $path = (string) tempnam(sys_get_temp_dir(), 'drm');
    file_put_contents($path, $bytes);

    try {
        return app(EpubDrmDetector::class)->isProtected($path);
    } finally {
        unlink($path);
    }
}

test('an EPUB with no encryption.xml is not protected', function () {
    expect(drmProtected(tinyEpub(4)))->toBeFalse();
});

test('font obfuscation with the IDPF or Adobe algorithm is not protection', function (string $algorithm) {
    expect(drmProtected(epubWith(['META-INF/encryption.xml' => encryptionXml($algorithm)])))->toBeFalse();
})->with(['http://www.idpf.org/2008/embedding', 'http://ns.adobe.com/pdf/enc#RC']);

test('both obfuscation algorithms together, or an encryption.xml with no encrypted entries, are not protection', function () {
    expect(drmProtected(epubWith(['META-INF/encryption.xml' => encryptionXml('http://www.idpf.org/2008/embedding', 'http://ns.adobe.com/pdf/enc#RC')])))->toBeFalse()
        ->and(drmProtected(epubWith(['META-INF/encryption.xml' => encryptionXml()])))->toBeFalse();
});

test('any other algorithm is protection', function (string $algorithm) {
    expect(drmProtected(epubWith(['META-INF/encryption.xml' => encryptionXml($algorithm)])))->toBeTrue();
})->with(['http://www.w3.org/2001/04/xmlenc#aes128-cbc', 'http://www.w3.org/2001/04/xmlenc#aes256-cbc', 'http://example.com/unknown']);

test('one protected entry among obfuscated fonts is enough', function () {
    expect(drmProtected(epubWith(['META-INF/encryption.xml' => encryptionXml('http://www.idpf.org/2008/embedding', 'http://www.w3.org/2001/04/xmlenc#aes128-cbc')])))->toBeTrue();
});

test('an encrypted entry that names no method is protection', function () {
    $xml = '<encryption xmlns="urn:oasis:names:tc:opendocument:xmlns:container" xmlns:enc="http://www.w3.org/2001/04/xmlenc#"><enc:EncryptedData><enc:CipherData/></enc:EncryptedData></encryption>';

    expect(drmProtected(epubWith(['META-INF/encryption.xml' => $xml])))->toBeTrue();
});

test('an encryption.xml that is not valid XML, or declares entities, counts as protected (fails closed)', function (string $xml) {
    expect(drmProtected(epubWith(['META-INF/encryption.xml' => $xml])))->toBeTrue();
})->with([
    'not closed' => ['<not-closed'],
    'empty' => [''],
    'an entity declaration' => ['<?xml version="1.0"?><!DOCTYPE encryption [<!ENTITY x "y">]><encryption/>'],
]);
