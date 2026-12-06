<?php

namespace App\Reader\Archives;

/**
 * A Kindle book (MOBI, AZW3 or KF8: one PalmDB family, P7-R1) recognised from its header, never its name. Only the 78-byte PalmDB header,
 * the record list and the first record's 16-byte PalmDOC header are read.
 */
class MobiInspector
{
    private const PDB_HEADER = 78;

    /**
     * BOOKMOBI (type and creator) at byte 60, at least one record, and a first record whose PalmDOC header lies inside the file.
     */
    public function matches(string $path): bool
    {
        return $this->palmDoc($path) !== null;
    }

    /**
     * The PalmDOC header's encryption field (bytes 12-13 of the first record) is 1 (old Mobipocket) or 2 (Mobipocket DRM): the publisher locked it.
     */
    public function isEncrypted(string $path): bool
    {
        $header = $this->palmDoc($path);

        return $header !== null && in_array(self::number(substr($header, 12, 2)), [1, 2], true);
    }

    /**
     * The first record's PalmDOC header, or null when this is not a Kindle book or the header is not where the record list says.
     */
    private function palmDoc(string $path): ?string
    {
        $size = @filesize($path);
        $handle = @fopen($path, 'rb');

        if ($handle === false || $size === false) {
            return null;
        }

        try {
            $head = (string) fread($handle, self::PDB_HEADER + 8);

            if (strlen($head) < self::PDB_HEADER + 8 || substr($head, 60, 8) !== 'BOOKMOBI' || self::number(substr($head, 76, 2)) < 1) {
                return null;
            }

            $offset = self::number(substr($head, self::PDB_HEADER, 4));

            if ($offset < self::PDB_HEADER + 8 || $offset + 16 > $size || fseek($handle, $offset) !== 0) {
                return null;
            }

            $header = (string) fread($handle, 16);

            return strlen($header) === 16 ? $header : null;
        } finally {
            fclose($handle);
        }
    }

    /**
     * A big-endian unsigned number, as PalmDB stores every field.
     */
    private static function number(string $bytes): int
    {
        $value = 0;

        foreach (str_split($bytes) as $byte) {
            $value = ($value << 8) | ord($byte);
        }

        return $value;
    }
}
