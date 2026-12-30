<?php

use App\Models\Media;
use App\Models\PlatformLink;
use App\Models\User;
use App\Models\UserFollow;
use App\Notifications\NewEpisodeAvailable;

/*
 * The return prompt in a real tab: not in the click that opens the platform, but when the tab is looked at again, and answered with one tap.
 * The platform here is this very server under a path that does not exist, so nothing outside is ever opened.
 */

beforeEach(function () {
    config(['bookflix.platforms.webtoon.confirmed' => true, 'bookflix.platforms.webtoon.url_patterns' => ['127.0.0.1']]);

    $this->actingAs($this->reader = User::factory()->create());
    $this->story = Media::factory()->novel()->create(['title' => 'Harbour Lights']);
    PlatformLink::factory()->for($this->story)->create(['platform' => 'webtoon', 'series_url' => 'https://127.0.0.1/s', 'episode_url_template' => 'https://127.0.0.1/ep/{episode}']);
    $this->follow = UserFollow::factory()->for($this->reader)->for($this->story)->create(['platform' => 'webtoon', 'last_episode_read' => 42]);

    $this->link = 'document.querySelector("[data-test=continue-webtoon]")';
    $this->comeBack = 'document.dispatchEvent(new Event("visibilitychange"))';
    $this->fits = 'document.documentElement.scrollWidth <= window.innerWidth';
});

test('coming back from the platform asks once, and Yes moves the reader on', function () {
    $page = visit(route('stories.show', $this->story->slug), ['viewport' => ['width' => 1280, 'height' => 800]])->wait(1);

    $page->assertSee('Continue on Webtoon, Episode 43')
        ->assertScript("{$this->link}.getAttribute('target')", '_blank')
        ->assertScript("{$this->link}.getAttribute('rel').includes('noopener')", true)
        ->assertDontSee('Did you finish Episode 43?');

    // Coming back without having opened anything asks nothing.
    $page->script($this->comeBack);
    $page->wait(0.5)->assertDontSee('Did you finish');

    $page->click('[data-test=continue-webtoon]')->wait(1)->assertDontSee('Did you finish Episode 43?');
    $page->script($this->comeBack);

    $page->wait(1)->assertSee('Did you finish Episode 43?')
        ->assertNoAccessibilityIssues()
        ->click('[data-platform-follow] button:has-text("Yes")')->wait(1)
        ->assertDontSee('Did you finish Episode 43?')
        ->assertSee('Continue on Webtoon, Episode 44');

    expect($this->follow->fresh()->last_episode_read)->toBe(43);
});

test('on a phone the story page and the Library hold the prompt without scrolling sideways', function () {
    $this->follow->update(['opened_episode' => 43, 'opened_at' => now()]);
    $phone = ['viewport' => ['width' => 375, 'height' => 667]];

    visit(route('stories.show', $this->story->slug), $phone)->wait(1)
        ->assertSee('Did you finish Episode 43?')
        ->assertScript($this->fits, true)
        ->fill('[data-test=episode-webtoon]', '50')
        ->click('[data-platform-follow] button:has-text("Save")')->wait(1)
        ->assertSee('Continue on Webtoon, Episode 51')
        ->assertDontSee('Did you finish')
        ->assertNoJavaScriptErrors();

    $this->follow->update(['opened_episode' => 51, 'opened_at' => now()]);

    visit(route('library.index'), $phone)->wait(1)
        ->assertSee('Did you finish Episode 51?')
        ->assertScript($this->fits, true)
        ->assertNoAccessibilityIssues()
        ->click('[data-platform-follow] button:has-text("Not yet")')->wait(1)
        ->assertDontSee('Did you finish')
        ->assertNoJavaScriptErrors();

    expect($this->follow->fresh()->last_episode_read)->toBe(50);
});

test('a new episode is a row in the Library whose link opens it, and coming back asks about it', function () {
    $this->reader->notifyNow(new NewEpisodeAvailable($this->follow->link(), 45));

    $page = visit(route('library.index'), ['viewport' => ['width' => 375, 'height' => 667]])->wait(1)
        ->assertSee('Episode 45 of Harbour Lights is out.')
        ->assertScript($this->fits, true)
        ->assertNoAccessibilityIssues()
        ->screenshot(filename: 'zz-notice-375');

    $page->click('[data-test=new-episodes] a')->wait(1)
        ->assertDontSee('is out.')
        ->assertDontSee('Did you finish');
    $page->script($this->comeBack);

    $page->wait(1)->assertSee('Did you finish Episode 43?')->assertNoJavaScriptErrors();
});
