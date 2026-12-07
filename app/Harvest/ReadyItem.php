<?php

namespace App\Harvest;

use App\Harvest\Models\RawRecord;

/**
 * One harvested item as the admin screen shows it: what it is, its file (format, size, checksum, scan state) and why it may be copied (the
 * licence, the source's own statement, the evidence link and the jurisdiction, and the licence gate's verdict). It crosses the internal API as
 * JSON, so `fromArray()` trusts nothing it reads: the evidence link is kept only when it is https, because the screen renders it as a link.
 */
final readonly class ReadyItem
{
    /**
     * @param  list<string>  $creators
     */
    public function __construct(
        public int $recordId,
        public string $title,
        public array $creators,
        public string $source,
        public ?string $format,
        public ?int $bytes,
        public ?string $sha256,
        public ?string $scanStatus,
        public ?string $license,
        public ?string $rightsStatement,
        public ?string $evidenceUrl,
        public ?string $jurisdiction,
        public ?string $autoAssessment,
    ) {}

    /**
     * From a record with its source, file and evidence loaded.
     */
    public static function fromRecord(RawRecord $record): self
    {
        $normalized = is_array($record->payload['normalized'] ?? null) ? $record->payload['normalized'] : [];

        return self::fromArray([
            'record_id' => $record->id,
            'title' => $normalized['title'] ?? '',
            'creators' => $normalized['creators'] ?? [],
            'source' => $record->source->name,
            'format' => $record->file?->format->value,
            'bytes' => $record->file?->bytes,
            'sha256' => $record->file?->sha256,
            'scan_status' => $record->file?->scan_status,
            'license' => $record->evidence?->license,
            'rights_statement' => $record->evidence?->rights_statement,
            'evidence_url' => $record->evidence?->evidence_url,
            'jurisdiction' => $record->evidence?->jurisdiction,
            'auto_assessment' => $record->evidence?->auto_assessment->value,
        ]);
    }

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $creators = is_array($data['creators'] ?? null) ? array_values(array_filter($data['creators'], is_string(...))) : [];
        $url = self::text($data['evidence_url'] ?? null);

        return new self(
            recordId: is_int($data['record_id'] ?? null) ? $data['record_id'] : 0,
            title: self::text($data['title'] ?? null) ?? '',
            creators: $creators,
            source: self::text($data['source'] ?? null) ?? '',
            format: self::text($data['format'] ?? null),
            bytes: is_int($data['bytes'] ?? null) ? $data['bytes'] : null,
            sha256: self::text($data['sha256'] ?? null),
            scanStatus: self::text($data['scan_status'] ?? null),
            license: self::text($data['license'] ?? null),
            rightsStatement: self::text($data['rights_statement'] ?? null),
            evidenceUrl: $url !== null && str_starts_with(strtolower($url), 'https://') ? $url : null,
            jurisdiction: self::text($data['jurisdiction'] ?? null),
            autoAssessment: self::text($data['auto_assessment'] ?? null),
        );
    }

    /**
     * @return array{record_id: int, title: string, creators: list<string>, source: string, format: ?string, bytes: ?int, sha256: ?string, scan_status: ?string, license: ?string, rights_statement: ?string, evidence_url: ?string, jurisdiction: ?string, auto_assessment: ?string}
     */
    public function toArray(): array
    {
        return [
            'record_id' => $this->recordId,
            'title' => $this->title,
            'creators' => $this->creators,
            'source' => $this->source,
            'format' => $this->format,
            'bytes' => $this->bytes,
            'sha256' => $this->sha256,
            'scan_status' => $this->scanStatus,
            'license' => $this->license,
            'rights_statement' => $this->rightsStatement,
            'evidence_url' => $this->evidenceUrl,
            'jurisdiction' => $this->jurisdiction,
            'auto_assessment' => $this->autoAssessment,
        ];
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}
