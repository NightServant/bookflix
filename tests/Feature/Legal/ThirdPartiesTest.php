<?php

use App\Enums\CoverPolicy;
use App\Legal\ThirdParties;
use App\Models\ExternalSource;

function party(string $key): ?array
{
    return collect(ThirdParties::all())->firstWhere('key', $key);
}

test('the AI service is named by the host of its configured address, and only while AI is on', function () {
    config(['bookflix.ai.enabled' => true, 'bookflix.ai.base_url' => 'https://llm.example.test/v1']);
    expect(party('ai')['hosts'])->toBe(['llm.example.test']);

    config(['bookflix.ai.enabled' => false]);
    expect(party('ai'))->toBeNull();

    config(['bookflix.ai.enabled' => true, 'bookflix.ai.base_url' => '']);
    expect(party('ai'))->toBeNull();
});

test('mail is named only when it leaves the app', function () {
    config(['mail.default' => 'log']);
    expect(party('mail'))->toBeNull();

    config(['mail.default' => 'array']);
    expect(party('mail'))->toBeNull();

    config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.test']);
    expect(party('mail')['hosts'])->toBe(['smtp.example.test']);

    config(['mail.default' => 'postmark']);
    expect(party('mail')['name'])->toContain('postmark');
});

test('a failover mailer names every mailer that leaves the app', function () {
    config(['mail.default' => 'failover', 'mail.mailers.failover' => ['transport' => 'failover', 'mailers' => ['smtp', 'log']], 'mail.mailers.smtp.host' => 'smtp.example.test']);

    expect(party('mail')['hosts'])->toBe(['smtp.example.test']);
});

test('object storage is named when a private disk is s3, with its endpoint host', function () {
    config(['bookflix.reader.disk' => 's3', 'filesystems.disks.s3.driver' => 's3', 'filesystems.disks.s3.endpoint' => 'https://s3.example.test']);
    expect(party('storage')['hosts'])->toBe(['s3.example.test']);

    config(['bookflix.reader.disk' => 'local', 'bookflix.exports.disk' => 'local', 'bookflix.avatar_disk' => 'public', 'livewire.temporary_file_upload.disk' => 'local']);
    expect(party('storage'))->toBeNull();
});

test('the security log service is named by its host only while logs are shipped to it', function () {
    config(['logging.channels.security.driver' => 'custom', 'logging.channels.security.url' => 'https://logs.example.test/loki/api/v1/push']);
    expect(party('logs')['hosts'])->toBe(['logs.example.test']);

    config(['logging.channels.security.driver' => 'daily']);
    expect(party('logs'))->toBeNull();

    config(['logging.channels.security.driver' => 'custom', 'logging.channels.security.url' => null]);
    expect(party('logs'))->toBeNull();
});

test('the ML service, the catalog sources and the cover hosts always come from config', function () {
    config(['services.ml.url' => 'http://ml.internal.test:8001']);

    expect(party('ml')['hosts'])->toBe(['ml.internal.test'])
        ->and(party('catalog')['hosts'])->toContain('api.mangadex.org', 'openlibrary.org')
        ->and(party('covers')['hosts'])->toContain('uploads.mangadex.org', 'covers.openlibrary.org');
});

test('a provider with no class is not named', function () {
    config(['bookflix.providers.wikidata_test' => ['class' => null, 'allowed_hosts' => ['nope.example.test']]]);

    expect(collect(ThirdParties::all())->pluck('hosts')->flatten()->all())->not->toContain('nope.example.test');
});

test('every entry has a name, a role and what it receives', function () {
    config(['bookflix.ai.enabled' => true, 'bookflix.ai.base_url' => 'https://llm.example.test/v1', 'mail.default' => 'smtp', 'services.ml.url' => 'http://ml.internal.test:8001']);

    foreach (ThirdParties::all() as $party) {
        expect($party)->toHaveKeys(['key', 'name', 'hosts', 'role', 'data'])
            ->and(trim($party['name']))->not->toBe('')
            ->and(trim($party['role']))->not->toBe('')
            ->and(trim($party['data']))->not->toBe('');
    }
});

test('Vercel Web Analytics is named only while it is on', function () {
    config(['bookflix.analytics.vercel' => false]);
    expect(party('analytics'))->toBeNull();

    config(['bookflix.analytics.vercel' => true]);
    expect(party('analytics')['name'])->toBe('Vercel Web Analytics')
        ->and(party('analytics')['role'])->toContain('sets no cookies');
});

test('the cover hosts leave out every source whose covers Bookflix serves itself (P6-R20)', function () {
    ExternalSource::factory()->create(['key' => 'mangadex', 'cover_policy' => CoverPolicy::Cache]);
    ExternalSource::factory()->create(['key' => 'anilist', 'cover_policy' => CoverPolicy::Hotlink]);

    expect(party('covers')['hosts'])->toContain('s4.anilist.co')
        ->not->toContain('uploads.mangadex.org');
});

test('with every source\'s covers served by Bookflix, no cover host is named', function () {
    foreach (collect(config('bookflix.providers'))->filter(fn (array $provider) => $provider['class'] !== null)->keys() as $key) {
        ExternalSource::query()->updateOrCreate(['key' => $key], ExternalSource::factory()->raw(['key' => $key, 'cover_policy' => CoverPolicy::Cache]));
    }

    expect(party('covers'))->toBeNull()
        ->and(party('catalog'))->not->toBeNull();
});

test('the privacy page says there is no analytics only while there is none', function () {
    config(['bookflix.analytics.vercel' => false]);
    $this->get(route('legal.privacy'))->assertOk()->assertSee('Bookflix uses no analytics, advertising or error-tracking service.')->assertDontSee('Vercel Web Analytics');

    config(['bookflix.analytics.vercel' => true]);
    $this->get(route('legal.privacy'))->assertOk()->assertDontSee('uses no analytics')->assertSee('Vercel Web Analytics')->assertSee('its analytics sets no cookies');
});
