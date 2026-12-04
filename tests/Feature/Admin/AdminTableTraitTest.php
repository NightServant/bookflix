<?php

use App\Models\User;
use Livewire\Attributes\Url;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\Support\AdminTableProbe;

/*
 * The AdminTable trait every admin table uses (A4, Task 5.2): search, filters, sort and page in the query string, ten rows a page, a sort
 * whitelist, back to page 1 when the list changes, and a search that takes % and _ literally.
 */

function probe(array $query = []): Testable
{
    return Livewire::withQueryParams($query)->test(AdminTableProbe::class);
}

test('search, a filter and the page work together and the total is exact', function () {
    User::factory()->count(12)->create(['name' => 'Ada Match', 'is_admin' => true]);
    User::factory()->count(5)->create(['name' => 'Ada Reader']);
    User::factory()->count(20)->create(['name' => 'Someone Else']);

    $page = probe(['q' => 'ada', 'role' => 'admin', 'page' => 2])->instance()->rows();

    expect($page->total())->toBe(12)->and($page->count())->toBe(2)->and($page->perPage())->toBe(10);
});

test('changing the search, the sort or a filter returns to page 1', function (string $property, string $value) {
    User::factory()->count(25)->create();

    probe(['page' => 3])->assertSet('paginators.page', 3)->set($property, $value)->assertSet('paginators.page', 1);
})->with([['search', 'x'], ['sort', 'name'], ['role', 'admin']]);

test('sorting by a column header also returns to page 1', function () {
    User::factory()->count(25)->create();

    probe(['page' => 3])->call('sortBy', 'name')->assertSet('paginators.page', 1);
});

test('a page past the end shows the last page instead of an empty table', function () {
    User::factory()->count(25)->create();

    expect(probe(['page' => 9])->instance()->rows()->currentPage())->toBe(3);
});

test('an unknown sort falls back to the default and never reaches SQL', function () {
    User::factory()->count(3)->create();

    probe(['sort' => 'password'])->assertSet('sort', '')->call('sortBy', 'two_factor_secret')->assertSet('sort', '');
    probe()->set('sort', '-remember_token')->assertSet('sort', '');
    probe()->call('sortBy', 'name')->assertSet('sort', 'name')->call('sortBy', 'name')->assertSet('sort', '-name');
});

test('the sort orders the rows, and the default applies when none is chosen', function () {
    User::factory()->create(['name' => 'Bea', 'created_at' => now()->subDays(2)]);
    User::factory()->create(['name' => 'Ada', 'created_at' => now()->subDay()]);
    User::factory()->create(['name' => 'Cy', 'created_at' => now()->subDays(3)]);

    expect(probe()->instance()->rows()->pluck('name')->all())->toBe(['Ada', 'Bea', 'Cy'])
        ->and(probe(['sort' => 'name'])->instance()->rows()->pluck('name')->all())->toBe(['Ada', 'Bea', 'Cy'])
        ->and(probe(['sort' => '-name'])->instance()->rows()->pluck('name')->all())->toBe(['Cy', 'Bea', 'Ada'])
        ->and(probe(['sort' => 'created_at'])->instance()->rows()->pluck('name')->all())->toBe(['Cy', 'Bea', 'Ada']);
});

test('percent and underscore in a search are literal', function () {
    User::factory()->create(['name' => 'Plain Name']);
    User::factory()->create(['name' => '100% Reader']);

    expect(probe(['q' => '%'])->instance()->rows()->total())->toBe(1)
        ->and(probe(['q' => '_'])->instance()->rows()->total())->toBe(0)
        ->and(probe(['q' => '  '])->instance()->rows()->total())->toBe(2);
});

test('search, sort and every filter are in the query string', function (string $property) {
    $attributes = (new ReflectionProperty(AdminTableProbe::class, $property))->getAttributes(Url::class);

    expect($attributes)->toHaveCount(1);
})->with(['search', 'sort', 'role']);

test('the search is q in the query string', function () {
    expect((new ReflectionProperty(AdminTableProbe::class, 'search'))->getAttributes(Url::class)[0]->getArguments())->toBe(['as' => 'q']);
});
