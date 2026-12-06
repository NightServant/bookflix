<?php

namespace Tests\Support\Harvest;

use App\Catalog\Data\ProviderRecord;
use App\Harvest\Models\Source;

/**
 * Helpers the harvest tests share: the fake adapter, canned records and approved sources. Nothing here reaches the network.
 */
final class HarvestTesting
{
    /**
     * Switch the harvester on for the test, with a contact address, and register the fake adapter as `demo`.
     */
    public static function useFakeAdapter(): void
    {
        FakeHarvestAdapter::reset();
        config([
            'bookflix.harvest.enabled' => true,
            'bookflix.harvest.contact_email' => 'ops@example.test',
            'bookflix.harvest.adapters.demo' => FakeHarvestAdapter::class,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function approvedSource(string $key = 'demo', array $attributes = []): Source
    {
        return Source::factory()->approved()->create(['key' => $key, 'adapter' => 'demo', ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function record(string $id, string $title, ?string $rights = 'Public domain in the USA.', array $payload = []): ProviderRecord
    {
        return new ProviderRecord('demo', $id, [
            'title' => $title,
            'creators' => ['Ada Example'],
            'rights' => $rights,
            'file_url' => "https://library.example/books/{$id}.epub",
            ...$payload,
        ], "https://library.example/books/{$id}", now()->toImmutable());
    }
}
