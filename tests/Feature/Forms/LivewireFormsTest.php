<?php

use App\Ai\Assistant\AssistantRunner;
use App\Enums\ReportReason;
use App\Models\Collection;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\MediaDeweyClass;
use App\Models\Profile;
use App\Models\ReadingProgress;
use App\Models\Report;
use App\Models\Review;
use App\Models\User;
use App\Models\UserPreference;
use Database\Seeders\DeweySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/*
 * Every Livewire form (Task 6.8, the L rows of the Phase 6 form table): an invalid submission puts its message on the field and stores nothing,
 * and a good one confirms itself. The server-error case of each form is the browser test tests/Browser/FormErrorsTest.php (Task 6.7).
 * Forms whose states another test already proves are named in the Phase 6 ledger, not repeated here: the Settings switches
 * (ToggleSavingTest), signing out other sessions (ActiveSessionsTest), deactivating (DeactivateAccountTest), the assistant's reply
 * (AssistantPageTest) and adding a file (UploadPageTest).
 */

afterEach(fn () => Livewire::flushState());

beforeEach(function () {
    Queue::fake();
    // Nothing here may reach a real host: the story page asks for outside reviews, the assistant for a reply.
    Http::fake();
    Storage::fake(ContentSource::disk());
});

dataset('invalid submissions', [
    'review' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('story-reviews', ['mediaId' => Media::factory()->create()->id])->set('body', ''),
        'save', 'body', fn () => Review::query()->count(),
    ],
    'story report' => [
        function () {
            $review = Review::factory()->create();

            return Livewire::actingAs(User::factory()->create())->test('story-reviews', ['mediaId' => $review->media_id])
                ->call('openReport', 'review', $review->id)->set('reason', '');
        },
        'sendReport', 'reason', fn () => Report::query()->count(),
    ],
    'reading progress' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('library-controls', ['media' => Media::factory()->create()])->set('percent', '120'),
        'logProgress', 'percent', fn () => ReadingProgress::query()->count(),
    ],
    'new collection on the story page' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('library-controls', ['media' => Media::factory()->create()])->set('newCollection', ''),
        'createCollection', 'newCollection', fn () => Collection::query()->count(),
    ],
    'assistant message' => [
        function () {
            // On, as the assistant's own tests turn it on; every host is faked above, and the length check runs before any reply is asked for.
            config()->set('bookflix.ai.enabled', true);

            return Livewire::actingAs(User::factory()->create())->test('pages::assistant.index')->set('message', str_repeat('a', AssistantRunner::MAX_MESSAGE + 1));
        },
        'send', 'message', fn () => DB::table('assistant_messages')->count(),
    ],
    'profile' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('pages::settings.profile')->set('name', ''),
        'updateProfileInformation', 'name', fn () => User::query()->orderBy('id')->pluck('name')->all(),
    ],
    'reading profile' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('pages::settings.profile')->set('headline', str_repeat('x', 300)),
        'updateReadingProfile', 'headline', fn () => Profile::query()->orderBy('id')->pluck('headline')->all(),
    ],
    'reading preferences' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('pages::settings.preferences')->set('genres', ['no-such-genre']),
        'save', 'genres.0', fn () => UserPreference::query()->count(),
    ],
    'collection edit' => [
        function () {
            $user = User::factory()->create();
            $collection = Collection::factory()->for($user)->create(['name' => 'Classics', 'slug' => 'classics']);

            return Livewire::actingAs($user)->test('pages::collections.show', ['slug' => $collection->slug])->set('name', '');
        },
        'save', 'name', fn () => Collection::query()->orderBy('id')->pluck('name')->all(),
    ],
    'new collection on the collections page' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('pages::collections.index')->set('name', ''),
        'create', 'name', fn () => Collection::query()->count(),
    ],
    'file upload' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('pages::library.upload'),
        'save', 'file', fn () => ContentSource::query()->count(),
    ],
    'staff pick' => [
        fn () => Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.staff-picks.index')->call('create')->set('name', ''),
        'save', 'name', fn () => Collection::query()->count(),
    ],
    'class change' => [
        function () {
            test()->seed(DeweySeeder::class);
            $row = classified(Media::factory()->create(), '813', status: 'pending')->deweyClasses()->first();

            return Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.classifications.index')
                ->call('openChange', $row->id)->set('code', '999.99');
        },
        'save', 'code', fn () => MediaDeweyClass::query()->orderBy('id')->get()->map->only(['dewey_class_id', 'review_status'])->all(),
    ],
    'media edit' => [
        fn () => Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.media.edit', ['media' => Media::factory()->create()])->set('title', ''),
        'save', 'title', fn () => Media::query()->orderBy('id')->pluck('title')->all(),
    ],
    'content verification' => [
        function () {
            $source = ContentSource::factory()->create();

            return Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.content.index')->call('edit', $source->id)->set('license', '  ');
        },
        'save', 'license', fn () => ContentSource::query()->whereNotNull('verified_at')->count(),
    ],
    'admin name' => [
        fn () => Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.settings')->set('name', ''),
        'updateName', 'name', fn () => User::query()->orderBy('id')->pluck('name')->all(),
    ],
]);

test('an invalid submission shows its message on the field and stores nothing', function (Closure $arrange, string $method, string $field, Closure $stored) {
    $form = $arrange();
    $before = $stored();

    $form->call($method)->assertHasErrors($field);

    $message = $form->errors()->first($field);
    expect($message)->not->toBe('');
    $form->assertSee($message);
    expect($stored())->toEqual($before);
})->with('invalid submissions');

dataset('good submissions', [
    'review' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('story-reviews', ['mediaId' => Media::factory()->create()->id])->set('body', 'Patient and strange.'),
        'save', 'Review posted.',
    ],
    'story report' => [
        function () {
            $review = Review::factory()->create();

            return Livewire::actingAs(User::factory()->create())->test('story-reviews', ['mediaId' => $review->media_id])
                ->call('openReport', 'review', $review->id)->set('reason', ReportReason::Spam->value);
        },
        'sendReport', 'Thanks. A moderator will look at it.',
    ],
    'reading progress' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('library-controls', ['media' => Media::factory()->create(['title' => 'Kindred'])])->set('percent', '40'),
        'logProgress', 'of Kindred.',
    ],
    'new collection on the story page' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('library-controls', ['media' => Media::factory()->create(['title' => 'Kindred'])])->set('newCollection', 'Sundays'),
        'createCollection', 'Kindred was added to Sundays.',
    ],
    'profile' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('pages::settings.profile')->set('name', 'Ada Reader'),
        'updateProfileInformation', 'Profile updated.',
    ],
    'reading profile' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('pages::settings.profile')->set('headline', 'Reads at night'),
        'updateReadingProfile', 'Reading profile updated.',
    ],
    'reading preferences' => [
        fn () => Livewire::actingAs(User::factory()->create())->test('pages::settings.preferences'),
        'save', 'Preferences saved.',
    ],
    'collection edit' => [
        function () {
            $user = User::factory()->create();
            $collection = Collection::factory()->for($user)->create(['name' => 'Classics', 'slug' => 'classics']);

            return Livewire::actingAs($user)->test('pages::collections.show', ['slug' => $collection->slug])->set('name', 'Old Favourites');
        },
        'save', 'Collection saved.',
    ],
    'staff pick' => [
        fn () => Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.staff-picks.index')->call('create')->set('name', 'Quiet Sundays'),
        'save', 'Quiet Sundays is saved.',
    ],
    'class change' => [
        function () {
            test()->seed(DeweySeeder::class);
            $row = classified(Media::factory()->create(), '813', status: 'pending')->deweyClasses()->first();

            return Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.classifications.index')
                ->call('openChange', $row->id)->set('code', '823');
        },
        'save', '823',
    ],
    'media edit' => [
        fn () => Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.media.edit', ['media' => Media::factory()->create()])->set('title', 'Fixed'),
        'save', 'Saved. Edited fields are locked against sync.',
    ],
    'content verification' => [
        function () {
            $source = ContentSource::factory()->ready()->create();

            return Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.content.index')
                ->call('edit', $source->id)->set('license', 'Public domain in the United States');
        },
        'save', 'is verified.',
    ],
    'admin name' => [
        fn () => Livewire::actingAs(User::factory()->admin()->create())->test('pages::admin.settings')->set('name', 'Desk Two'),
        'updateName', 'Name updated.',
    ],
]);

test('a good submission confirms itself with a success toast', function (Closure $arrange, string $method, string $toast) {
    $arrange()->call($method)->assertHasNoErrors()
        ->assertDispatched('toast-show', fn (string $event, array $params): bool => ($params['dataset']['variant'] ?? null) === 'success' && str_contains($params['slots']['text'], $toast));
})->with('good submissions');

test('a new collection opens its own page', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test('pages::collections.index')->set('name', 'Sundays')->call('create')
        ->assertHasNoErrors()->assertRedirect(route('collections.show', 'sundays'));

    expect($user->collections()->pluck('name')->all())->toBe(['Sundays']);
});

test('a switch holds only a boolean, whatever a crafted request sends', function () {
    $user = User::factory()->create();
    $page = Livewire::actingAs($user)->test('pages::settings.privacy');

    // The Settings switches are typed bool, so there is nothing to mistype: text is turned into true or false before any rule runs, and an
    // array is refused outright.
    expect($page->set('personalizationEnabled', 'x')->get('personalizationEnabled'))->toBeBool()
        ->and($user->profile->fresh()->personalization_enabled)->toBeBool()
        ->and(fn () => $page->set('personalizationEnabled', ['x']))->toThrow(TypeError::class);
});
