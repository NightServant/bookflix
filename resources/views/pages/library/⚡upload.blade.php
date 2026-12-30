<?php

use App\Actions\Reader\DeleteContentSource;
use App\Actions\Reader\RematchUpload;
use App\Enums\AccessType;
use App\Enums\ContentFormat;
use App\Models\ContentSource;
use App\Models\Media;
use App\Reader\Cbz\CbrConverter;
use App\Reader\UploadContentSource;
use App\Reader\Uploads\UploadMatcher;
use App\Reader\Uploads\UploadMetadata;
use App\Reader\Uploads\UploadMetadataReader;
use App\Reader\Uploads\UploadQuota;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Number;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/*
 * Add your own files (9.7, Task 7.8): the reader picks or drops up to `max_batch` files. Each goes up on its own (resources/js/upload.js) into
 * `incoming`, and `receive()` reads what the file says it is, matches it to a catalog story when that is certain (UploadMatcher) and adds a row.
 * The reader fixes or picks the story of each row, confirms once that the copies are theirs, and Upload adds every row through
 * UploadContentSource, one at a time: a refused file gets its own message and the rest go on. The checking, the caps, the quota and the hourly
 * limit are UploadContentSource's. Your files lists the reader's files by series, in reading order, each with Change story (RematchUpload) and
 * Delete (DeleteContentSource), which both check the file is the reader's own. Every action asks the reader gate again.
 */
new #[Title('Add your own file')] class extends Component {
    use WithFileUploads;

    /** The most stories the picker holds: the reader's library first, then the catalog by title; typing searches the whole catalog on the server. */
    private const PICKER_LIMIT = 50;

    /** The story a link to this page chose (`?story=`): the story of any file nothing else places. */
    public string $story = '';

    /** What the reader typed in a story picker: two letters or more filter the list by title or creator. */
    public string $storySearch = '';

    /**
     * The file that has just gone up, until `receive()` takes it.
     *
     * @var TemporaryUploadedFile|null
     */
    public $incoming = null;

    /**
     * The files of this selection: `{id, name, size, type, detected, story, status: queued|added|error, error}`. Locked: only the methods below
     * change them, so a row's story is always one `setRowStory` checked.
     *
     * @var list<array{id: string, name: string, size: int, type: string, detected: ?string, story: string, status: string, error: ?string}>
     */
    #[Locked]
    public array $rows = [];

    /**
     * The uploaded file of each queued row, by row id.
     *
     * @var array<string, TemporaryUploadedFile>
     */
    #[Locked]
    public array $queued = [];

    /**
     * What each row's story picker holds, by row id; every change goes through `setRowStory`.
     *
     * @var array<string, string>
     */
    public array $picks = [];

    public bool $own = false;

    /** How many files the last Upload added. */
    public int $added = 0;

    public function mount(): void
    {
        Gate::authorize('use-reader-side');

        $slug = request()->query('story');

        if (is_string($slug) && $this->visibleStory($slug) !== null) {
            $this->story = $slug;
        }
    }

    /**
     * Takes the file that has just gone up: reads what it says it is, picks its story when the catalog has exactly one, and queues its row.
     * A file past `max_batch` in this selection is dropped with a message instead.
     */
    public function receive(UploadMetadataReader $reader, UploadMatcher $matcher): void
    {
        Gate::authorize('use-reader-side');

        $file = $this->incoming;
        $this->incoming = null;

        if (! $file instanceof TemporaryUploadedFile) {
            return;
        }

        $this->added = 0;
        $this->rows = array_values(array_filter($this->rows, fn (array $row): bool => $row['status'] !== 'added'));
        $this->resetErrorBag('file');

        $name = $this->displayName($file->getClientOriginalName());
        $row = ['id' => (string) Str::ulid(), 'name' => $name, 'size' => (int) $file->getSize(), 'type' => strtoupper(pathinfo($name, PATHINFO_EXTENSION)), 'detected' => null, 'story' => '', 'status' => 'queued', 'error' => null];
        $max = (int) config('bookflix.reader.upload.max_batch');

        if (count($this->queued) >= $max) {
            $file->delete();
            $this->rows[] = [...$row, 'status' => 'error', 'error' => (string) __('You can add up to :count files at a time.', ['count' => $max])];

            return;
        }

        $metadata = $reader->read($this->localPath($file), $this->formatFromName($name), $file->getClientOriginalName());
        $match = $matcher->match($metadata, auth()->user());
        $story = $match->slug ?? ($this->story !== '' && $this->visibleStory($this->story) !== null ? $this->story : '');

        $this->queued[$row['id']] = $file;
        $this->picks[$row['id']] = $story;
        $this->rows[] = [...$row, 'detected' => $this->detected($metadata), 'story' => $story];
    }

    /**
     * Sets the story of a queued row: a story this reader may see, or '' to clear it.
     */
    public function setRowStory(string $id, string $slug): void
    {
        Gate::authorize('use-reader-side');

        $index = $this->rowIndex($id);

        if ($index === null || $this->rows[$index]['status'] !== 'queued') {
            return;
        }

        if ($slug !== '' && $this->visibleStory($slug) === null) {
            $this->rows[$index]['error'] = (string) __('Choose a story from the catalog.');

            return;
        }

        $this->picks[$id] = $slug;
        $this->rows[$index]['story'] = $slug;
        $this->rows[$index]['error'] = null;
    }

    /**
     * A row's story picker changed (`picks.<row id>`).
     */
    public function updatedPicks(mixed $value, string $key): void
    {
        $this->setRowStory($key, is_string($value) ? $value : '');
    }

    public function removeRow(string $id): void
    {
        Gate::authorize('use-reader-side');

        ($this->queued[$id] ?? null)?->delete();
        unset($this->queued[$id], $this->picks[$id]);
        $this->rows = array_values(array_filter($this->rows, fn (array $row): bool => $row['id'] !== $id));
    }

    /**
     * Adds every queued row, one at a time. A row with no story, or a file UploadContentSource refuses, gets its own message and the loop goes on.
     */
    public function save(UploadContentSource $uploads): void
    {
        Gate::authorize('use-reader-side');

        $this->added = 0;

        if ($this->queued === []) {
            $this->addError('file', __('Choose a file to add.'));

            return;
        }

        $this->validate(['own' => ['accepted']], ['own.accepted' => __('Confirm that this is your own copy.')]);

        foreach ($this->rows as $index => $row) {
            $file = $this->queued[$row['id']] ?? null;

            if ($row['status'] !== 'queued' || $file === null) {
                continue;
            }

            $media = $row['story'] === '' ? null : $this->visibleStory($row['story']);

            if ($media === null) {
                $this->rows[$index]['error'] = $row['story'] === '' ? (string) __('Choose the story this file belongs to.') : (string) __('Choose a story from the catalog.');

                continue;
            }

            try {
                $uploads->handle(auth()->user(), $media, $file);
                $this->rows[$index] = [...$row, 'status' => 'added', 'error' => null];
                $this->added++;
            } catch (ValidationException $e) {
                $this->rows[$index] = [...$row, 'status' => 'error', 'error' => $e->validator->errors()->first()];
            }

            $file->delete();
            unset($this->queued[$row['id']], $this->picks[$row['id']]);
        }

        if ($this->queued === []) {
            $this->own = false;
        }

        unset($this->files, $this->groups, $this->used);
    }

    public function delete(int $id, DeleteContentSource $delete): void
    {
        Gate::authorize('use-reader-side');

        $source = ContentSource::query()->find($id);

        abort_if($source === null, 404);

        $delete->handle(auth()->user(), $source);

        unset($this->files, $this->groups, $this->used);
    }

    /**
     * Change story: moves one of the reader's files to another story they may see.
     */
    public function rematch(int $id, string $slug, RematchUpload $rematch): void
    {
        Gate::authorize('use-reader-side');

        $source = ContentSource::query()->find($id);

        abort_if($source === null, 404);

        $media = Media::query()->where('slug', $slug)->first();

        if ($media === null) {
            throw ValidationException::withMessages(['media' => __('Choose a story from the catalog.')]);
        }

        $rematch->handle(auth()->user(), $source, $media);

        unset($this->files, $this->groups);
    }

    /**
     * What the pickers offer: the stories this reader may see (the mature gate applies), their own library first, plus every story a row holds.
     *
     * @return array<string, string> slug => "Title · Creators"
     */
    #[Computed]
    public function stories(): array
    {
        $user = auth()->user();

        $term = trim($this->storySearch);
        $like = '%'.addcslashes($term, '%_\\').'%';

        $media = Media::query()->visibleTo($user)->with('creators')
            ->when(mb_strlen($term) >= 2, fn (Builder $query) => $query->where(fn (Builder $query) => $query->where('title', 'ilike', $like)->orWhereHas('creators', fn (Builder $creator) => $creator->where('name', 'ilike', $like))))
            ->orderByRaw('exists (select 1 from user_library where user_library.media_id = media.id and user_library.user_id = ?) desc', [$user->id])
            ->orderBy('title')
            ->limit(self::PICKER_LIMIT)
            ->get();

        $held = collect($this->rows)->pluck('story')->push($this->story)->filter()->unique()->diff($media->pluck('slug'));

        if ($held->isNotEmpty()) {
            $media = $media->concat(Media::query()->visibleTo($user)->with('creators')->whereIn('slug', $held->all())->get());
        }

        return $media->mapWithKeys(function (Media $story): array {
            $creators = $story->creators->sortBy('pivot.position')->pluck('name')->unique()->take(2)->implode(', ');

            return [$story->slug => $creators === '' ? $story->title : $story->title.' · '.$creators];
        })->all();
    }

    /**
     * The reader's own files, newest first.
     *
     * @return Collection<int, ContentSource>
     */
    #[Computed]
    public function files(): Collection
    {
        return ContentSource::query()
            ->where('access_type', AccessType::UserOwned)
            ->where('owner_user_id', auth()->id())
            ->with('media.series')
            ->latest('id')
            ->get();
    }

    /**
     * Your files by series: each file under the first series of its story (by id), the series by title and the files in reading order
     * (`media_series.position`, then title, a file with no position last); files whose story is in no series, or was deleted, under "Other files".
     *
     * @return list<array{title: string, series: bool, files: list<ContentSource>}>
     */
    #[Computed]
    public function groups(): array
    {
        $groups = [];

        foreach ($this->files as $source) {
            $series = $source->media?->series->sortBy('id')->first();
            $key = $series === null ? 'other' : 'series-'.$series->id;

            $groups[$key] ??= ['title' => $series->title ?? (string) __('Other files'), 'series' => $series !== null, 'files' => []];
            $groups[$key]['files'][] = ['source' => $source, 'position' => $series?->pivot?->position];
        }

        uasort($groups, fn (array $a, array $b): int => [! $a['series'], mb_strtolower($a['title'])] <=> [! $b['series'], mb_strtolower($b['title'])]);

        return array_values(array_map(function (array $group): array {
            usort($group['files'], fn (array $a, array $b): int => [$a['position'] === null, (float) $a['position'], mb_strtolower((string) $a['source']->media?->title)]
                <=> [$b['position'] === null, (float) $b['position'], mb_strtolower((string) $b['source']->media?->title)]);

            return [...$group, 'files' => array_column($group['files'], 'source')];
        }, $groups));
    }

    #[Computed]
    public function used(): int
    {
        return app(UploadQuota::class)->used(auth()->user());
    }

    /** The quota in bytes. */
    #[Computed]
    public function quota(): int
    {
        return app(UploadQuota::class)->limit();
    }

    /**
     * The sizes line, built from config. CBR is only mentioned when this server can unpack it.
     */
    #[Computed]
    public function limits(): string
    {
        $mb = fn (string $key): string => Number::fileSize((int) ((float) config('bookflix.reader.upload.'.$key) * 1048576), precision: 0);
        $comics = app(CbrConverter::class)->available() ? __('CBZ or CBR') : __('CBZ');

        return __('EPUB up to :epub · MOBI up to :mobi · FB2 up to :fb2 · PDF up to :pdf · :comics up to :cbz', ['epub' => $mb('epub_mb'), 'mobi' => $mb('mobi_mb'), 'fb2' => $mb('fb2_mb'), 'pdf' => $mb('pdf_mb'), 'comics' => $comics, 'cbz' => $mb('cbz_mb')]);
    }

    #[Computed]
    public function accept(): string
    {
        return app(CbrConverter::class)->available() ? '.epub,.mobi,.azw3,.fb2,.pdf,.cbz,.cbr' : '.epub,.mobi,.azw3,.fb2,.pdf,.cbz';
    }

    private function visibleStory(string $slug): ?Media
    {
        return Media::query()->visibleTo(auth()->user())->where('slug', $slug)->first();
    }

    private function rowIndex(string $id): ?int
    {
        foreach ($this->rows as $index => $row) {
            if ($row['id'] === $id) {
                return $index;
            }
        }

        return null;
    }

    /**
     * Where the uploaded file can be read for its metadata: its own path, or '' when its disk gives none (a bucket), and the name alone is read.
     */
    private function localPath(TemporaryUploadedFile $file): string
    {
        try {
            return (string) $file->getRealPath();
        } catch (RuntimeException) {
            return '';
        }
    }

    /**
     * The format the name suggests, only to choose which metadata to look for (UploadContentSource decides the real one from the bytes).
     */
    private function formatFromName(string $name): ContentFormat
    {
        return match (strtolower(pathinfo($name, PATHINFO_EXTENSION))) {
            'epub' => ContentFormat::Epub,
            'cbz' => ContentFormat::Cbz,
            'cbr' => ContentFormat::Cbr,
            'fb2' => ContentFormat::Fb2,
            'mobi', 'azw3', 'azw' => ContentFormat::Mobi,
            default => ContentFormat::Pdf,
        };
    }

    /**
     * What the file says it is, in a line: "Tide Cycle, volume 2", "Saga of Lights, chapter 13" or its title.
     */
    private function detected(UploadMetadata $metadata): ?string
    {
        return match (true) {
            $metadata->series !== null && $metadata->volume !== null => (string) __(':series, volume :number', ['series' => $metadata->series, 'number' => $metadata->volume]),
            $metadata->series !== null && $metadata->chapter !== null => (string) __(':series, chapter :number', ['series' => $metadata->series, 'number' => $metadata->chapter]),
            default => $metadata->title ?? $metadata->series,
        };
    }

    /**
     * The client name kept only to show: the last path part, control characters removed, at most 255 characters.
     */
    private function displayName(string $name): string
    {
        $name = Str::afterLast(str_replace('\\', '/', $name), '/');

        return mb_substr((string) preg_replace('/[\p{Cc}\p{Cf}]+/u', '', $name), 0, 255);
    }
};
?>

@php
    // "1.2 MB", "38 MB", "2 GB": one decimal only when it says something.
    $size = fn (int $bytes): string => (string) preg_replace('/\.0(?= )/', '', Number::fileSize($bytes, precision: 1));
    $max = (int) config('bookflix.reader.upload.max_batch');
    $contact = config('bookflix.legal.contact_email');
    $link = 'focus-ring rounded-control text-ink underline underline-offset-4 hover:text-ink-subtle';
@endphp

<div class="pb-8">
    <x-page-header :eyebrow="__('Library')" :title="__('Add your own file')" :description="__('Read a DRM-free copy you own, with your place saved like any other story. Only you can see and open the files you add.')" />

    <div class="mt-8 flex flex-col items-start gap-6 lg:flex-row lg:gap-10">
        <form
            wire:submit="save"
            x-data="bulkUpload({ max: {{ $max }}, strings: @js(['tooMany' => __('You can add up to :count files at a time.', ['count' => $max]), 'failed' => __('This file could not be uploaded. Try again.'), 'cancelled' => __('The upload was cancelled.')]) })"
            class="w-full min-w-0 rounded-card border border-hairline bg-surface-card p-5 sm:p-7 lg:w-[47.5rem] lg:max-w-full"
        >
            @php
                $fileError = $errors->first('file');
            @endphp

            @if ($errors->has('user'))
                <p role="alert" class="mb-6 rounded-control bg-surface-input p-4 text-meta text-ink">{{ $errors->first('user') }}</p>
            @endif

            {{-- 1: the files --}}
            <section aria-labelledby="upload-step-file">
                <h2 id="upload-step-file" class="flex items-center gap-3 text-lead text-ink">
                    <span aria-hidden="true" class="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-surface-input text-meta text-ink-subtle">1</span>
                    {{ __('Choose the files') }}
                </h2>

                <div
                    x-on:dragover.prevent="dragging = true"
                    x-on:dragleave.prevent="dragging = false"
                    x-on:drop.prevent="drop($event)"
                    x-bind:class="dragging ? 'border-ink bg-surface-input' : 'border-border-input'"
                    class="mt-4 flex flex-col items-center gap-4 rounded-card border border-dashed px-4 py-8 text-center"
                >
                    <span aria-hidden="true" class="inline-flex size-12 items-center justify-center rounded-full bg-surface-input text-ink"><flux:icon name="arrow-up-tray" variant="outline" class="size-6" /></span>
                    <p class="text-body text-ink-subtle">{{ __('Drag files here, or') }}</p>

                    <input
                        type="file"
                        id="upload-file"
                        name="files"
                        multiple
                        x-on:change="choose($event)"
                        accept="{{ $this->accept }}"
                        aria-describedby="upload-limits {{ $fileError ? 'upload-file-error' : '' }}"
                        class="peer sr-only"
                    >
                    <label for="upload-file" class="inline-flex min-h-11 cursor-pointer items-center justify-center rounded-control bg-surface-input px-5 text-body font-medium text-ink hover:bg-surface-input/80 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent-electric">{{ __('Choose files') }}</label>

                    <p id="upload-limits" class="text-meta text-ink-subtle">{{ $this->limits }} · {{ __('Up to :count files at a time', ['count' => $max]) }}</p>
                </div>

                @if ($fileError)
                    <p id="upload-file-error" role="alert" class="mt-3 text-meta text-ink">{{ $fileError }}</p>
                @endif

                <ul aria-label="{{ __('Files to add') }}" class="mt-4 space-y-3" x-show="items.length || {{ count($rows) }}">
                    {{-- On their way: one row per file, with its own progress. --}}
                    <template x-for="item in items" :key="item.key">
                        <li data-upload-row data-upload-sending class="rounded-card bg-surface-input p-3 ps-4">
                            <div class="flex items-center gap-3">
                                <flux:icon name="document-text" variant="outline" class="size-6 shrink-0 text-ink-subtle" />
                                <p class="min-w-0 flex-1 truncate text-body font-medium text-ink" x-text="item.name"></p>
                                <button type="button" x-show="item.error" x-on:click="dismiss(item.key)" x-bind:aria-label="@js(__('Dismiss')) + ' ' + item.name" class="focus-ring inline-flex size-11 shrink-0 items-center justify-center rounded-control text-ink-subtle hover:text-ink">
                                    <flux:icon name="x-mark" variant="outline" class="size-5" />
                                </button>
                            </div>
                            <div x-show="! item.error" class="mt-2">
                                <div role="progressbar" x-bind:aria-label="@js(__('Uploading')) + ' ' + item.name" aria-valuemin="0" aria-valuemax="100" x-bind:aria-valuenow="item.progress" x-bind:aria-valuetext="item.progress + '%'" class="h-1 overflow-hidden bg-ink-muted/35">
                                    <div class="h-full bg-ink" x-bind:style="'width: ' + item.progress + '%'"></div>
                                </div>
                            </div>
                            <p x-show="item.error" role="alert" class="mt-2 text-meta text-ink" x-text="item.error"></p>
                        </li>
                    </template>

                    {{-- Uploaded: the story it goes to, fixed or picked here. --}}
                    @foreach ($rows as $row)
                        <li wire:key="row-{{ $row['id'] }}" data-upload-row data-status="{{ $row['status'] }}" class="rounded-card bg-surface-input p-3 ps-4">
                            <div class="flex items-center gap-3">
                                <flux:icon :name="$row['status'] === 'added' ? 'check-circle' : 'document-text'" variant="outline" class="size-6 shrink-0 text-ink-subtle" />
                                <div class="min-w-0 flex-1">
                                    <p class="truncate text-body font-medium text-ink">{{ $row['name'] }}</p>
                                    <p class="text-meta text-ink-subtle">
                                        {{ $row['type'] !== '' ? $row['type'].' · ' : '' }}{{ $size($row['size']) }}@if ($row['detected'] && $row['status'] === 'queued') · {{ __('Reads as :what', ['what' => $row['detected']]) }}@endif
                                    </p>
                                </div>
                                @if ($row['status'] !== 'added')
                                    <button type="button" wire:click="removeRow('{{ $row['id'] }}')" aria-label="{{ __('Remove :name', ['name' => $row['name']]) }}" class="focus-ring inline-flex size-11 shrink-0 items-center justify-center rounded-control text-ink-subtle hover:text-ink">
                                        <flux:icon name="x-mark" variant="outline" class="size-5" />
                                    </button>
                                @endif
                            </div>

                            @if ($row['status'] === 'queued')
                                <div class="mt-2">
                                    <div role="progressbar" aria-label="{{ __('Uploading :name', ['name' => $row['name']]) }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="100" aria-valuetext="{{ __('Uploaded') }}" class="h-1 overflow-hidden bg-ink-muted/35">
                                        <div class="h-full w-full bg-ink"></div>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <x-combobox
                                        wire:model.live="picks.{{ $row['id'] }}"
                                        :options="$this->stories"
                                        :label="__('Story for :name', ['name' => $row['name']])"
                                        search="storySearch"
                                        :hide-label="true"
                                        :placeholder="__('Search the catalog for its story')"
                                        wire:key="pick-{{ $row['id'] }}"
                                    />
                                </div>
                            @elseif ($row['status'] === 'added')
                                <p role="status" class="mt-2 text-meta text-ink">{{ __('Added') }}</p>
                            @endif

                            @if ($row['error'])
                                <p role="alert" class="mt-2 text-meta text-ink">{{ $row['error'] }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>

                <p class="mt-3 text-meta text-ink-subtle">{{ __('Bookflix picks the story when the file names it clearly. Check each one, and search the catalog for any it could not place. Your progress is kept on that story.') }}</p>
            </section>

            {{-- 2: confirm --}}
            <section aria-labelledby="upload-step-confirm" class="mt-8">
                <h2 id="upload-step-confirm" class="flex items-center gap-3 text-lead text-ink">
                    <span aria-hidden="true" class="inline-flex size-8 shrink-0 items-center justify-center rounded-full bg-surface-input text-meta text-ink-subtle">2</span>
                    {{ __('Confirm') }}
                </h2>
                <div class="mt-4">
                    {{-- The native box drawn like the filter checkboxes: it fills white when checked, never red (red is for calls to action only). --}}
                    <label class="inline-flex min-h-11 cursor-pointer items-center gap-3 text-body text-ink">
                        <input type="checkbox" wire:model="own" class="filter-check" aria-describedby="upload-own-note upload-terms" @error('own') aria-invalid="true" aria-errormessage="upload-own-error" @enderror>
                        <span>{{ __('This is my own copy, and it has no DRM.') }}</span>
                    </label>
                    <p id="upload-own-note" class="mt-1 text-meta text-ink-subtle">{{ __('Bookflix stores the file privately for you. It\'s never shared or shown to anyone else.') }}</p>
                    <p id="upload-terms" class="mt-1 text-meta text-ink-subtle">
                        {{ __('Only add files you have the right to use. Rights holders can ask for a file to be removed:') }}
                        @if (filled($contact))
                            <a href="mailto:{{ $contact }}" class="{{ $link }} wrap-anywhere">{{ $contact }}</a>.
                        @else
                            {{-- TODO(owner): takedown contact address (BOOKFLIX_LEGAL_CONTACT_EMAIL) --}}
                            <a href="{{ route('legal.terms') }}#copyright" class="{{ $link }}">{{ __('see the Terms of Use') }}</a>.
                        @endif
                    </p>
                    @error('own')
                        <p id="upload-own-error" role="alert" class="mt-2 text-meta text-ink">{{ $message }}</p>
                    @enderror
                </div>
            </section>

            @if ($added > 0)
                <p role="status" class="mt-6 flex items-center gap-2 rounded-control bg-surface-input p-4 text-body text-ink">
                    <flux:icon name="check" variant="outline" class="size-5 shrink-0" />
                    {{ trans_choice('Added. Open it from the story or from Your files.|Added :count files. Open them from their stories or from Your files.', $added, ['count' => $added]) }}
                </p>
            @endif

            <div class="mt-8 grid grid-cols-2 gap-3 sm:flex sm:justify-end">
                <x-cta variant="secondary" :href="route('library.index')" wire:navigate class="sm:min-w-32">{{ __('Cancel') }}</x-cta>
                <x-cta type="submit" x-bind:disabled="busy" wire:loading.attr="disabled" wire:target="save" class="sm:min-w-32 disabled:opacity-50">{{ __('Upload') }}</x-cta>
            </div>
        </form>

        <section aria-labelledby="your-files" class="w-full shrink-0 rounded-card border border-hairline bg-surface-card p-5 sm:p-7 lg:w-[25rem]">
            <h2 id="your-files" class="text-lead text-ink">{{ __('Your files') }}</h2>

            <x-upload-quota-meter :used="$this->used" :quota="$this->quota" class="mt-4" />

            @forelse ($this->groups as $group)
                <div wire:key="group-{{ $loop->index }}-{{ Str::slug($group['title']) }}" class="mt-5" data-file-group>
                    <h3 class="text-meta font-medium text-ink-subtle">{{ $group['title'] }}</h3>
                    <ul class="mt-1 divide-y divide-hairline">
                        @foreach ($group['files'] as $source)
                            @php
                                // A story deleted since the upload leaves the file: it is listed as removed, with Delete and no Read link.
                                $title = $source->media?->title ?? __('Story removed');
                            @endphp
                            <li wire:key="file-{{ $source->id }}" x-data="{ moving: false, slug: '' }" class="py-3">
                                <div class="flex items-center gap-2">
                                    <div class="min-w-0 flex-1">
                                        <p @class(['truncate text-body', 'text-ink' => $source->media !== null, 'text-ink-subtle' => $source->media === null])>{{ $title }}</p>
                                        <p class="text-meta text-ink-subtle">{{ $source->format->label() }} · {{ $size((int) $source->byte_size) }}@if ($source->status->value === 'pending') · {{ __('Converting') }}@elseif ($source->status->value === 'failed') · {{ __('Could not be converted') }}@endif</p>
                                    </div>
                                    @if ($source->status->value === 'ready' && $source->media !== null)
                                        <a href="{{ route('reader.show', ['slug' => $source->media->slug, 'source' => $source->id]) }}" aria-label="{{ __('Read :title', ['title' => $title]) }}" class="focus-ring inline-flex size-11 shrink-0 items-center justify-center rounded-control text-ink hover:bg-surface-input">
                                            <flux:icon name="book-open" variant="outline" class="size-6" />
                                        </a>
                                    @endif
                                    <button type="button" x-on:click="moving = ! moving" x-bind:aria-expanded="moving" aria-controls="move-{{ $source->id }}" aria-label="{{ __('Change story of :title', ['title' => $title]) }}" class="focus-ring inline-flex size-11 shrink-0 items-center justify-center rounded-control text-ink hover:bg-surface-input">
                                        <flux:icon name="arrows-right-left" variant="outline" class="size-6" />
                                    </button>
                                    <button type="button" wire:click="delete({{ $source->id }})" wire:confirm="{{ __('Delete this file? Your place in the story is kept.') }}" aria-label="{{ __('Delete :title', ['title' => $title]) }}" class="focus-ring inline-flex size-11 shrink-0 items-center justify-center rounded-control text-ink hover:bg-surface-input">
                                        <flux:icon name="trash" variant="outline" class="size-6" />
                                    </button>
                                </div>

                                <div id="move-{{ $source->id }}" x-show="moving" x-cloak style="display: none" class="mt-3 space-y-3">
                                    <x-combobox x-model="slug" :options="$this->stories" :label="__('New story for :title', ['title' => $title])" search="storySearch" :hide-label="true" :placeholder="__('Search the catalog')" />
                                    <div class="flex justify-end gap-3">
                                        <x-cta variant="secondary" type="button" x-on:click="moving = false">{{ __('Cancel') }}</x-cta>
                                        <x-cta type="button" :loading="true" wire:target="rematch" x-bind:disabled="! slug" x-on:click="$wire.rematch({{ $source->id }}, slug).then(() => { moving = false })">{{ __('Move') }}</x-cta>
                                    </div>
                                    <p class="text-meta text-ink-subtle">{{ __('Your place in this story stays with it.') }}</p>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @empty
                <p class="mt-4 text-body text-ink-subtle">{{ __('Nothing added yet.') }}</p>
            @endforelse

            @error('media')
                <p role="alert" class="mt-3 text-meta text-ink">{{ $message }}</p>
            @enderror

            <p class="mt-4 text-meta text-ink-subtle">{{ __('Deleting a file keeps your place in the story. Up to :count uploads an hour.', ['count' => (int) config('bookflix.reader.upload.per_hour')]) }}</p>
        </section>
    </div>
</div>
