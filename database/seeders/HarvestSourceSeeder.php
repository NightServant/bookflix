<?php

namespace Database\Seeders;

use App\Harvest\Enums\SourceAccess;
use App\Harvest\Models\Source;
use Illuminate\Database\Seeder;

/**
 * The first two harvest sources, on the harvest connection, both switched off and unapproved. The vetting fields come from the brief (F3) and
 * docs/superpowers/plans/mp2-phase-8-vetting.md; nothing was fetched to fill them. Running it again updates the descriptions and never touches an
 * approval or the switch: only `php artisan harvest:approve` does that, run by the owner.
 */
class HarvestSourceSeeder extends Seeder
{
    public function run(): void
    {
        Source::query()->updateOrCreate(['key' => 'gutenberg'], [
            'name' => 'Project Gutenberg',
            'base_url' => 'https://www.gutenberg.org',
            'adapter' => 'gutenberg',
            'access_type' => SourceAccess::BulkDump,
            'license_policy' => 'us_public_domain',
            'jurisdiction' => 'US',
            'rate_limit_per_minute' => 10,
            'cadence' => 'daily',
            'vetting' => [
                'official_site' => 'https://www.gutenberg.org',
                'machine_readable_licence' => 'Each book\'s RDF record (dcterms:rights), for example "Public domain in the USA."',
                'automation_allowed' => 'unknown, owner to check (the catalogue file and the RDF records only)',
                'jurisdictions' => ['US'],
                'conditions' => 'Official catalogue files and mirrors only, never crawl the site. A few books are still under copyright: each is checked against its own record.',
                'role' => 'adapter',
            ],
        ]);

        Source::query()->updateOrCreate(['key' => 'standardebooks'], [
            'name' => 'Standard Ebooks',
            'base_url' => 'https://standardebooks.org',
            'adapter' => 'standardebooks',
            'access_type' => SourceAccess::Opds,
            'license_policy' => 'us_public_domain',
            'jurisdiction' => 'US',
            'rate_limit_per_minute' => 6,
            'cadence' => 'daily',
            'vetting' => [
                'official_site' => 'https://standardebooks.org',
                'machine_readable_licence' => 'The rights element of each feed entry',
                'automation_allowed' => 'unknown, owner to check (the public new-releases feed only)',
                'jurisdictions' => ['US'],
                'conditions' => 'Public-domain ebooks from the official feed; keep the attribution and the rights text with each file.',
                'role' => 'adapter',
            ],
        ]);
    }
}
