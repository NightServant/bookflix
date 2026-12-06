<?php

namespace App\Harvest;

use App\Enums\ContentFormat;
use App\Harvest\Enums\FileStatus;
use App\Harvest\Enums\LicenseVerdict;
use App\Harvest\Enums\RecordState;
use App\Harvest\Jobs\DownloadHarvestFile;
use App\Harvest\Models\HarvestFile;
use App\Harvest\Models\LicenseEvidence;
use App\Harvest\Models\RawRecord;

/**
 * Decides from the source's own rights statement (`payload.rights`) whether a record's file may be downloaded, by the source's licence policy
 * (`bookflix.harvest.license_policies`). Nothing is allowed by default: no statement, no allow match, a review match, a jurisdiction the policy
 * does not list, or a policy that is not configured all go to an admin's review; only an explicit block match blocks. Only an allowed record
 * gets a file row and a queued download.
 */
final class LicenseGate
{
    public function assess(RawRecord $record): LicenseEvidence
    {
        $record->loadMissing('source');
        $rights = is_array($record->payload['rights'] ?? null) ? $record->payload['rights'] : [];
        $text = self::string($rights['text'] ?? null);
        $jurisdiction = self::string($rights['jurisdiction'] ?? null);
        $evidenceUrl = self::string($rights['evidence_url'] ?? null);
        $verdict = self::verdict($text, $jurisdiction, $record->source->license_policy);

        $evidence = LicenseEvidence::query()->updateOrCreate(['raw_record_id' => $record->id], [
            'license' => $text === null ? null : mb_substr($text, 0, 255),
            'rights_statement' => $text,
            'evidence_url' => $evidenceUrl !== null && str_starts_with(strtolower($evidenceUrl), 'https://') ? mb_substr($evidenceUrl, 0, 2048) : null,
            'jurisdiction' => $jurisdiction === null ? null : mb_substr($jurisdiction, 0, 64),
            'auto_assessment' => $verdict,
            'reviewer' => null,
            'decision' => 'pending',
            'decided_at' => null,
        ]);

        $record->update(['state' => match ($verdict) {
            LicenseVerdict::Allowed => RecordState::Queued,
            LicenseVerdict::Review => RecordState::NeedsReview,
            LicenseVerdict::Blocked => RecordState::Blocked,
        }]);

        if ($verdict === LicenseVerdict::Allowed) {
            self::queueDownload($record);
        }

        return $evidence;
    }

    public static function verdict(?string $text, ?string $jurisdiction, string $policyKey): LicenseVerdict
    {
        $policy = config()->array('bookflix.harvest.license_policies', [])[$policyKey] ?? null;

        if ($text === null || ! is_array($policy)) {
            return LicenseVerdict::Review;
        }

        if (self::matches($text, $policy['block'] ?? [])) {
            return LicenseVerdict::Blocked;
        }

        if (self::matches($text, $policy['review'] ?? []) || ! self::matches($text, $policy['allow'] ?? [])) {
            return LicenseVerdict::Review;
        }

        $places = array_map(fn (mixed $place): string => strtoupper((string) $place), is_array($policy['jurisdictions'] ?? null) ? $policy['jurisdictions'] : []);

        return $jurisdiction !== null && in_array(strtoupper($jurisdiction), $places, true) ? LicenseVerdict::Allowed : LicenseVerdict::Review;
    }

    /**
     * The record's file row, from the offer stored with it, and its download on the harvest queue.
     */
    public static function queueDownload(RawRecord $record): void
    {
        $file = is_array($record->payload['file'] ?? null) ? $record->payload['file'] : [];
        $url = self::string($file['url'] ?? null);
        $format = ContentFormat::tryFrom((string) ($file['format'] ?? ''));

        if ($url === null || $format === null) {
            return;
        }

        HarvestFile::query()->firstOrCreate(['raw_record_id' => $record->id], ['format' => $format, 'source_url' => $url, 'status' => FileStatus::Queued]);
        DownloadHarvestFile::dispatch($record->id);
    }

    private static function matches(string $text, mixed $patterns): bool
    {
        foreach (is_array($patterns) ? $patterns : [] as $pattern) {
            if (is_string($pattern) && @preg_match($pattern, $text) === 1) {
                return true;
            }
        }

        return false;
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
