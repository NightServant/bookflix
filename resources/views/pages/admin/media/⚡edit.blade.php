<?php

use App\Enums\AgeRating;
use App\Enums\PublicationStatus;
use App\Jobs\GenerateAiSummary;
use App\Models\Media;
use Flux\Flux;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Edit media')] class extends Component {
    /**
     * The fields an admin can edit. Saving one locks it so the next sync leaves it alone.
     *
     * @var list<string>
     */
    private const FIELDS = ['title', 'description', 'age_rating', 'status'];

    public Media $media;

    public string $title = '';
    public string $description = '';
    public string $age_rating = '';
    public string $status = '';

    public function boot(): void
    {
        Gate::authorize('access-admin');
    }

    public function mount(Media $media): void
    {
        $this->media = $media;
        $this->fill(collect(self::FIELDS)->mapWithKeys(fn (string $field): array => [$field => (string) $this->stored($field)])->all());
    }

    /**
     * Save the form. Only fields that differ from what is stored are written and locked.
     */
    public function save(): void
    {
        Gate::authorize('access-admin');

        $validated = $this->validate([
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'age_rating' => [Rule::enum(AgeRating::class)],
            'status' => [Rule::enum(PublicationStatus::class)],
        ]);

        $validated['title'] = trim($validated['title']);
        $validated['description'] = filled($validated['description']) ? trim($validated['description']) : null;

        $changed = array_filter($validated, fn (mixed $value, string $field): bool => $value !== $this->stored($field), ARRAY_FILTER_USE_BOTH);

        if ($changed === []) {
            Flux::toast(text: __('Nothing to save.'));

            return;
        }

        $this->media->update([...$changed, 'locked_fields' => array_values(array_unique([...$this->media->locked_fields, ...array_keys($changed)]))]);

        if (isset($changed['title'])) {
            $this->media->refreshSearchText();
        }

        Flux::toast(variant: 'success', text: __('Saved. Edited fields are locked against sync.'));
    }

    /**
     * Let the provider sync overwrite a field again.
     */
    public function unlock(string $field): void
    {
        Gate::authorize('access-admin');

        $this->media->update(['locked_fields' => array_values(array_diff($this->media->locked_fields, [$field]))]);
    }

    /**
     * Queue a new AI summary of the description.
     */
    public function regenerateAiSummary(): void
    {
        Gate::authorize('access-admin');

        GenerateAiSummary::dispatch($this->media->id);
        Flux::toast(variant: 'success', text: __('AI summary queued.'));
    }

    /**
     * Delete the AI summary, so the story page shows the extractive one again.
     */
    public function clearAiSummary(): void
    {
        Gate::authorize('access-admin');

        $this->media->aiSummary()->delete();
        $this->media->unsetRelation('aiSummary');
    }

    /**
     * Soft delete a record that should not be in the catalogue.
     */
    public function remove(): void
    {
        Gate::authorize('access-admin');

        $this->media->delete();

        Flux::toast(text: __('Record removed.'));

        $this->redirectRoute('admin.media.index', navigate: true);
    }

    private function stored(string $field): mixed
    {
        $value = $this->media->getAttribute($field);

        return $value instanceof \BackedEnum ? $value->value : $value;
    }
}; ?>

<section class="py-8">
    <x-admin-header :back="route('admin.media.index')" :back-label="__('Media')" :eyebrow="$media->mediaType->name.' · '.$media->slug" :title="$media->title" :description="__('Edit this record’s details and save. A field you change is locked, so the next sync will not overwrite it.')" />

    <div class="mt-6 max-w-2xl space-y-6">
    <x-settings-card :title="__('Details')" :description="__('What readers see on the story page.')">
    <form wire:submit="save" class="space-y-6">
        <flux:input wire:model="title" :label="__('Title')" required />
        <flux:textarea wire:model="description" :label="__('Description')" rows="6" />

        <flux:select wire:model="age_rating" :label="__('Age rating')">
            @foreach (App\Enums\AgeRating::cases() as $case)
                <flux:select.option :value="$case->value">{{ str($case->value)->headline() }}</flux:select.option>
            @endforeach
        </flux:select>

        <flux:select wire:model="status" :label="__('Publication status')">
            @foreach (App\Enums\PublicationStatus::cases() as $case)
                <flux:select.option :value="$case->value">{{ str($case->value)->headline() }}</flux:select.option>
            @endforeach
        </flux:select>

        <x-cta variant="primary" type="submit" icon="check" data-test="save-media-button">{{ __('Save') }}</x-cta>
    </form>
    </x-settings-card>

    <x-settings-card :title="__('Locked Fields')" :description="__('A provider sync never overwrites these.')">
        <ul class="space-y-2">
            @forelse ($media->locked_fields as $field)
                <li wire:key="locked-{{ $field }}" class="flex items-center justify-between gap-3 rounded-card bg-surface-input px-4 py-2">
                    <span class="text-body text-ink">{{ str($field)->headline() }}</span>
                    <x-cta variant="outline" icon="lock-open" wire:click="unlock('{{ $field }}')" :aria-label="__('Unlock :field', ['field' => str($field)->headline()])">{{ __('Unlock') }}</x-cta>
                </li>
            @empty
                <li class="text-body text-ink-subtle">{{ __('None.') }}</li>
            @endforelse
        </ul>
    </x-settings-card>

    <x-settings-card :title="__('AI summary')" :description="__('A model-written summary of the description, shown on the story page with an AI-generated label.')">
        @php($aiSummary = $media->aiSummary()->first())
        <p class="text-body text-ink-subtle" data-test="ai-summary-text">{{ $aiSummary?->summary ?? __('None yet') }}</p>
        <div class="mt-3 flex flex-wrap gap-3">
            <x-cta variant="secondary" icon="sparkles" wire:click="regenerateAiSummary" data-test="regenerate-ai-summary-button">{{ __('Regenerate') }}</x-cta>
            @if ($aiSummary)
                <x-confirm-dialog
                    name="clear-ai-summary"
                    :title="__('Clear this AI summary?')"
                    :body="__('The story page stops showing it. Regenerate writes a new one.')"
                    :confirm="__('Clear summary')"
                    action="clearAiSummary"
                    :danger="false"
                >
                    <x-slot:trigger>
                        <x-cta variant="outline" icon="x-mark" data-test="clear-ai-summary-button">{{ __('Clear') }}</x-cta>
                    </x-slot:trigger>
                </x-confirm-dialog>
            @endif
        </div>
    </x-settings-card>

    <x-settings-card danger :title="__('Remove invalid record')" :description="__('Hides the record from the catalogue. It stays in the database.')">
        <x-confirm-dialog
            name="remove-media"
            :title="__('Remove this record from the catalogue?')"
            :body="__('Readers stop seeing “:title” anywhere. The record stays in the database and is listed under removed and merged.', ['title' => $media->title])"
            :confirm="__('Remove record')"
            action="remove"
        >
            <x-slot:trigger>
                <x-cta variant="danger" icon="trash" data-test="remove-media-button">{{ __('Remove') }}</x-cta>
            </x-slot:trigger>
        </x-confirm-dialog>
    </x-settings-card>
    </div>
</section>
