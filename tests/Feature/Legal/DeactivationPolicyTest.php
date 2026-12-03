<?php

use App\Enums\AccessType;
use App\Models\ContentSource;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

test('the policy, the modal, the settings card and the purge use one number of days', function () {
    config(['bookflix.privacy.deactivated_retention_days' => 45]);
    $this->actingAs($user = User::factory()->create());

    $this->get(route('legal.privacy'))->assertSee('45 days');
    Livewire::test('pages::settings.deactivate-account-modal')->assertSee('45 days');
    Livewire::test('pages::settings.deactivate-account-form')->assertSee('45 days');

    $user->forceFill(['deactivated_at' => now()->subDays(44)])->save();
    $this->artisan('bookflix:purge-deactivated-accounts')->assertSuccessful();
    expect($user->fresh())->not->toBeNull();

    $user->forceFill(['deactivated_at' => now()->subDays(46), 'deletion_notice_sent_at' => now()->subDay()])->save();
    $this->artisan('bookflix:purge-deactivated-accounts')->assertSuccessful();
    expect($user->fresh())->toBeNull();
});

test('the policy lists what deactivation does', function () {
    $html = $this->get(route('legal.privacy'))->getContent();
    preg_match('/<section id="deactivation".*?<\/section>/s', $html, $section);

    expect($section[0] ?? '')->toContain('signed out everywhere')->toContain('cannot sign in')
        ->toContain('uploaded books')->toContain('avatar')->toContain('Ask conversations')->toContain('export')
        ->toContain('search history')->toContain('token counts');
});

test('what the purge leaves behind is exactly what the policy says it leaves', function () {
    $user = User::factory()->create(['deactivated_at' => now()->subDays(31), 'deletion_notice_sent_at' => now()->subDay()]);
    ContentSource::factory()->create(['access_type' => AccessType::UserOwned, 'owner_user_id' => $user->id]);
    DB::table('search_queries')->insert(['user_id' => $user->id, 'session_hash' => str_repeat('a', 64), 'query' => 'dune', 'normalized' => 'dune', 'results_count' => 1, 'created_at' => now()]);
    DB::table('ai_usage')->insert(['user_id' => $user->id, 'feature' => 'assistant', 'model' => 'm', 'input_tokens' => 1, 'output_tokens' => 1, 'cached_input_tokens' => 0, 'created_at' => now()]);

    $this->artisan('bookflix:purge-deactivated-accounts')->assertSuccessful();

    expect(DB::table('users')->where('id', $user->id)->exists())->toBeFalse()
        ->and(DB::table('search_queries')->where('query', 'dune')->whereNull('user_id')->count())->toBe(1)
        ->and(DB::table('ai_usage')->where('feature', 'assistant')->whereNull('user_id')->count())->toBe(1)
        ->and(ContentSource::query()->where('access_type', AccessType::UserOwned)->count())->toBe(0);
});

test('a reader is told how to get a deactivated account back inside the window', function () {
    config(['bookflix.legal.contact_email' => 'privacy@example.test']);

    $this->get(route('legal.privacy'))->assertSee('before the days are up')->assertSee('mailto:privacy@example.test', false);
});

test('the deactivate dialog links what happens to my data', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('pages::settings.deactivate-account-modal')
        ->assertSee('What happens to my data')
        ->assertSeeHtml('href="'.route('legal.privacy').'#deactivation"');
});
