<?php

use App\Models\AiUsage;
use App\Models\AssistantConversation;
use App\Models\AssistantMessage;
use App\Models\SearchQuery;
use App\Models\User;
use App\Models\UserInteraction;
use App\Notifications\AccountDeletionNotice;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

/*
 * The data rules of P3-R24 to P3-R26: the day-29 email before an account is deleted, Ask chats archived and then deleted, and the logs
 * that only age. Days come from config('bookflix.privacy').
 */

test('the deletion notice goes out on day 29, once, with the date and the way to keep the account', function () {
    Notification::fake();

    $early = User::factory()->create(['deactivated_at' => now()->subDays(28)]);
    $due = User::factory()->create(['deactivated_at' => now()->subDays(29)->subMinute()]);
    $active = User::factory()->create();

    $this->artisan('bookflix:send-deletion-notices')->assertSuccessful();
    $this->artisan('bookflix:send-deletion-notices')->assertSuccessful();

    Notification::assertSentToTimes($due, AccountDeletionNotice::class, 1);
    Notification::assertNotSentTo([$early, $active], AccountDeletionNotice::class);
    expect($due->fresh()->deletion_notice_sent_at)->not->toBeNull()
        ->and($early->fresh()->deletion_notice_sent_at)->toBeNull();

    Notification::assertSentTo($due, AccountDeletionNotice::class, function (AccountDeletionNotice $notice) use ($due) {
        $mail = $notice->toMail($due->fresh());
        $text = implode(' ', [...$mail->introLines, ...$mail->outroLines]);

        return $notice->deletesOn->isSameDay($due->deactivated_at->copy()->addDays(30))
            && str_contains($text, $due->deactivated_at->format('j F Y'))
            && str_contains($text, $notice->deletesOn->format('j F Y'))
            && str_contains($text, 'bookflixadmin@gmail.com')
            && $mail->actionUrl === route('legal.privacy').'#deactivation';
    });
});

test('the purge never takes an account before its notice is 12 hours old', function () {
    Notification::fake();

    $user = User::factory()->create(['deactivated_at' => now()->subDays(31)]);

    $this->artisan('bookflix:purge-deactivated-accounts')->assertSuccessful();
    expect($user->fresh())->not->toBeNull();

    $this->artisan('bookflix:send-deletion-notices')->assertSuccessful();
    Notification::assertSentTo($user, AccountDeletionNotice::class, fn (AccountDeletionNotice $notice) => $notice->deletesOn->greaterThanOrEqualTo(now()->addHours(12)->subMinute()));

    $this->artisan('bookflix:purge-deactivated-accounts')->assertSuccessful();
    expect($user->fresh())->not->toBeNull();

    $this->travel(13)->hours();
    $this->artisan('bookflix:purge-deactivated-accounts')->assertSuccessful();
    expect($user->fresh())->toBeNull();
});

test('a notice sent before the current deactivation does not count', function () {
    Notification::fake();

    $user = User::factory()->create(['deactivated_at' => now()->subDays(31), 'deletion_notice_sent_at' => now()->subDays(40)]);

    $this->artisan('bookflix:purge-deactivated-accounts')->assertSuccessful();
    expect($user->fresh())->not->toBeNull();

    $this->artisan('bookflix:send-deletion-notices')->assertSuccessful();
    Notification::assertSentToTimes($user, AccountDeletionNotice::class, 1);
});

test('an unused chat is archived, then deleted with its messages, and a restored one starts over', function () {
    $owner = User::factory()->create();
    $chat = fn (array $state) => AssistantConversation::factory()->for($owner)->create($state);

    $idle = $chat(['updated_at' => now()->subDays(91)]);
    AssistantMessage::factory()->count(2)->for($idle, 'conversation')->create();
    $recent = $chat(['updated_at' => now()->subDays(89)]);
    $archivedLongAgo = $chat(['archived_at' => now()->subDays(31), 'updated_at' => now()->subDays(31)]);
    $archivedLately = $chat(['archived_at' => now()->subDays(29), 'updated_at' => now()->subDays(29)]);

    $this->artisan('bookflix:prune-chats')->assertSuccessful();

    expect($idle->fresh()->archived_at)->not->toBeNull()
        ->and($recent->fresh()->archived_at)->toBeNull()
        ->and($archivedLongAgo->fresh())->toBeNull()
        ->and($archivedLately->fresh())->not->toBeNull()
        ->and(AssistantMessage::where('assistant_conversation_id', $idle->id)->count())->toBe(2);

    $this->travel(31)->days();
    $archivedLately->fresh()->update(['archived_at' => null]);
    $this->artisan('bookflix:prune-chats')->assertSuccessful();

    expect($idle->fresh())->toBeNull()
        ->and(AssistantMessage::where('assistant_conversation_id', $idle->id)->count())->toBe(0)
        ->and($archivedLately->fresh()->archived_at)->toBeNull();
});

test('model:prune deletes old search history, AI token counts and activity, and keeps recent rows', function () {
    $user = User::factory()->create();

    SearchQuery::factory()->create(['created_at' => now()->subDays(91)]);
    $search = SearchQuery::factory()->create(['created_at' => now()->subDays(89)]);
    AiUsage::factory()->create(['created_at' => now()->subDays(91)]);
    $usage = AiUsage::factory()->create(['created_at' => now()->subDays(89)]);
    UserInteraction::factory()->for($user)->create(['occurred_at' => now()->subDays(366)]);
    $interaction = UserInteraction::factory()->for($user)->create(['occurred_at' => now()->subDays(364)]);

    $this->artisan('model:prune', ['--model' => [SearchQuery::class, AiUsage::class, UserInteraction::class]])->assertSuccessful();

    expect(SearchQuery::pluck('id')->all())->toBe([$search->id])
        ->and(AiUsage::pluck('id')->all())->toBe([$usage->id])
        ->and(UserInteraction::pluck('id')->all())->toBe([$interaction->id]);
});

test('the policy, the deactivate dialog and the archived chat list state the rules with days from config', function () {
    config([
        'bookflix.privacy.deactivated_retention_days' => 40, 'bookflix.privacy.deletion_notice_days' => 2,
        'bookflix.privacy.chat_archive_days' => 61, 'bookflix.privacy.chat_delete_days' => 17,
        'bookflix.privacy.search_days' => 33, 'bookflix.privacy.ai_usage_days' => 44, 'bookflix.privacy.interaction_days' => 222,
        'bookflix.ai.enabled' => true, 'bookflix.ai.base_url' => 'https://llm.test/v1',
    ]);

    $html = $this->get(route('legal.privacy'))->getContent();

    expect($html)->toContain('On day 38')->toContain('61 days')->toContain('17 days')->toContain('33 days')->toContain('44 days')->toContain('222 days')
        ->toContain('never deleted before that email has gone out');

    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.deactivate-account-modal')->assertSee('on day 38');
    Livewire::test('pages::assistant.index')->call('toggleArchived')
        ->assertSee('Chats you have not used for 61 days move here. An archived chat is deleted 17 days after it was archived.');
});
