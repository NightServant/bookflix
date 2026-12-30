<?php

namespace App\Licensing;

use App\Models\ContentLicense;
use App\Models\User;
use App\Notifications\LicenseExpiringSoon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * What the calendar does to licences: the files of one that has ended are taken down (their verification is withdrawn, the files stay, so a renewal
 * only needs them verified again, P9-R9), and the admins hear about one that ends soon. Each licence is handled once for each.
 */
class ExpireLicenses
{
    public function __construct(private readonly WithdrawUncoveredFiles $withdraw) {}

    /**
     * @return array{unpublished: int, warned: int}
     */
    public function handle(): array
    {
        return ['unpublished' => $this->unpublish(), 'warned' => $this->warn()];
    }

    private function unpublish(): int
    {
        $count = 0;

        foreach (ContentLicense::query()->ended()->whereNull('expired_handled_at')->lazyById() as $license) {
            $count += DB::transaction(function () use ($license): int {
                $license->update(['expired_handled_at' => now()]);

                return $this->withdraw->handle($license->media()->pluck('media.id')->all());
            });
        }

        return $count;
    }

    private function warn(): int
    {
        $licenses = ContentLicense::query()->expiring()->whereNotNull('approved_at')->whereNull('expiry_warned_at')->orderBy('ends_on')->get();

        if ($licenses->isEmpty()) {
            return 0;
        }

        $admins = User::query()->where('is_admin', true)->whereNull('deactivated_at')->get();

        foreach ($licenses as $license) {
            // Stamped first: a run that dies between the two leaves the licence on the work queue, and never mails twice.
            $license->update(['expiry_warned_at' => now()]);
            Notification::send($admins, new LicenseExpiringSoon($license));
        }

        return $licenses->count();
    }
}
