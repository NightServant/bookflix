<?php

namespace App\Harvest;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The admin screen's door to the harvester. With no `api_url` (the default) it reads and acts in process, through `ReadyQuery` and
 * `HarvestDesk`; with one, the harvester runs elsewhere and the same three calls go to its internal API over https with the service token.
 * Either way a refusal arrives as `HarvestRequestRefused` with the plain reason, and anything else that goes wrong fails loudly.
 */
final class HarvestApi
{
    public function __construct(private readonly ReadyQuery $query, private readonly HarvestDesk $desk) {}

    /**
     * @return array{ready: list<ReadyItem>, review: list<ReadyItem>}
     */
    public function ready(): array
    {
        $url = $this->url();

        if ($url === null) {
            return $this->query->ready();
        }

        $body = $this->answer($this->client()->get("{$url}/ready"));

        return ['ready' => $this->items($body['ready'] ?? null), 'review' => $this->items($body['review'] ?? null)];
    }

    public function promote(int $recordId, int $adminId): void
    {
        $url = $this->url();

        if ($url === null) {
            $this->desk->promote($recordId, $adminId);

            return;
        }

        $this->answer($this->client()->post("{$url}/promote", ['record' => $recordId, 'admin_id' => $adminId]));
    }

    public function decide(int $recordId, string $decision, int $adminId): void
    {
        $url = $this->url();

        if ($url === null) {
            $this->desk->decide($recordId, $decision, $adminId);

            return;
        }

        $this->answer($this->client()->post("{$url}/decide", ['record' => $recordId, 'decision' => $decision, 'admin_id' => $adminId]));
    }

    /**
     * The internal API's base address (`https://…/internal/harvest`), or null to work in process. The token is never sent over plain http.
     */
    private function url(): ?string
    {
        $url = config('bookflix.harvest.api_url');

        if (! is_string($url) || trim($url) === '') {
            return null;
        }

        if (! str_starts_with(strtolower($url), 'https://')) {
            throw new RuntimeException('HARVEST_API_URL must be an https address.');
        }

        return rtrim($url, '/');
    }

    private function client(): PendingRequest
    {
        $token = config('bookflix.harvest.service_token');

        if (! is_string($token) || $token === '') {
            throw new RuntimeException('HARVEST_SERVICE_TOKEN is not set, so the harvest API cannot be called.');
        }

        return Http::withToken($token)->acceptJson()->asJson()->timeout(15)->withoutRedirecting();
    }

    /**
     * @return array<mixed>
     */
    private function answer(Response $response): array
    {
        if (in_array($response->status(), [403, 404, 409, 422], true)) {
            $message = $response->json('message');

            throw new HarvestRequestRefused(is_string($message) && $message !== '' ? $message : __('The harvester refused the request.'), $response->status());
        }

        $response->throw();
        $body = $response->json();

        return is_array($body) ? $body : [];
    }

    /**
     * @return list<ReadyItem>
     */
    private function items(mixed $items): array
    {
        return array_values(array_map(ReadyItem::fromArray(...), array_filter(is_array($items) ? $items : [], is_array(...))));
    }
}
