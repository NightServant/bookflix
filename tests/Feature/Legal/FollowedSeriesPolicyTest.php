<?php

use App\Models\User;
use App\Notifications\NewEpisodeAvailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('the privacy policy says what we keep about followed series and that links leave Bookflix', function () {
    $this->get(route('legal.privacy'))->assertOk()
        ->assertSeeInOrder(['id="followed-series"', 'which series you follow', 'the episode you last read'], false)
        ->assertSee('href="#followed-series"', false)
        ->assertSee('third-party site')->assertSee('its own privacy policy')
        ->assertSee('Notices are deleted after '.config('bookflix.privacy.notice_days').' days');
});

test('deleting a deactivated account deletes its notices, and nobody else\'s', function () {
    $gone = User::factory()->create();
    $gone->forceFill(['deactivated_at' => now()->subDays(31), 'deletion_notice_sent_at' => now()->subDay()])->save();
    $stays = User::factory()->create();

    foreach ([$gone, $stays] as $user) {
        DB::table('notifications')->insert(['id' => (string) Str::uuid(), 'type' => NewEpisodeAvailable::class, 'notifiable_type' => $user->getMorphClass(), 'notifiable_id' => $user->id, 'data' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    }

    $this->artisan('bookflix:purge-deactivated-accounts')->assertSuccessful();

    expect(DB::table('notifications')->pluck('notifiable_id')->all())->toBe([$stays->id]);
});
