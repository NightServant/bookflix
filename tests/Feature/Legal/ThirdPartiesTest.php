<?php

use App\Legal\ThirdParties;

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
