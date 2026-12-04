<?php

use App\Models\Collection;
use App\Models\Media;
use App\Models\User;

/*
 * The staff pick editor in a real browser: Escape in the story search clears it rather than closing the editor and losing the draft, and Delete
 * asks first in a dialog that opens over the editor and acts on the pick being edited only.
 */

beforeEach(function () {
    $this->actingAs($this->admin = User::factory()->admin()->create());
    Media::factory()->novel()->create(['title' => 'Sir Nigel']);
});

test('Escape in a filled story search clears it and keeps the editor open; Escape again closes it', function () {
    $search = 'input[aria-label="Add a story by title or author"]';
    $page = visit('/admin/staff-picks', ['viewport' => ['width' => 1440, 'height' => 900]])->wait(0.6);

    $page->click('New staff pick')->wait(0.4)
        ->type('input[wire\\:model="name"]', 'Classic adventures')
        ->type($search, 'Sir Nigel')->wait(1)
        ->assertSee('Sir Nigel')
        ->keys($search, 'Escape')->wait(0.6)
        ->assertValue($search, '')
        ->assertValue('input[wire\\:model="name"]', 'Classic adventures')
        ->assertVisible($search)
        ->keys($search, 'Escape')->wait(0.6)
        ->assertMissing($search)
        ->assertNoJavaScriptErrors();
});

test('Delete asks first over the editor; Cancel keeps the pick, Confirm deletes that pick only', function () {
    Collection::factory()->create(['user_id' => $this->admin->id, 'name' => 'Pick A', 'updated_at' => now()->subDay()]);
    $b = Collection::factory()->create(['user_id' => $this->admin->id, 'name' => 'Pick B', 'updated_at' => now()]);
    $rows = '[data-test="admin-table-count"]';
    $page = visit('/admin/staff-picks', ['viewport' => ['width' => 1440, 'height' => 900]])->wait(0.6);

    // The row's own button: the name also sits in the chart's hidden table, which a click by text would find first.
    $page->click("button[wire\\:click=\"edit({$b->id})\"]")->wait(0.6)
        ->assertValue('input[wire\\:model="name"]', 'Pick B')
        ->click('[data-test="delete-staff-pick-button"]')->wait(0.6)
        ->assertSee('Delete Pick B?')
        ->assertSeeIn($rows, 'of 2 staff picks')
        ->click('[data-test="cancel-delete-staff-pick"]')->wait(0.6)
        ->assertDontSee('Delete Pick B?')
        ->assertValue('input[wire\\:model="name"]', 'Pick B')
        ->assertSeeIn($rows, 'of 2 staff picks')
        ->click('[data-test="delete-staff-pick-button"]')->wait(0.6)
        ->click('[data-test="confirm-delete-staff-pick"]')->wait(1)
        ->assertSeeIn($rows, 'of 1 staff pick')
        ->assertNoJavaScriptErrors();

    expect(Collection::query()->pluck('name')->all())->toBe(['Pick A']);
});
