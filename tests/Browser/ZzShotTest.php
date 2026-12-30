<?php
beforeEach(fn () => $this->slow = 'const send = window.fetch; window.fetch = (...r) => new Promise((ok) => setTimeout(ok, 5000)).then(() => send(...r)); true');
test('reader', function () {
    $u = App\Models\User::factory()->create();
    $m = App\Models\Media::factory()->count(9)->create(['cover_url' => '/favicon.svg']);
    $m->each(fn ($x) => App\Models\LibraryEntry::factory()->for($u)->for($x, 'media')->create());
    $this->actingAs($u);
    $p = visit('/library', ['viewport' => ['width' => 1280, 'height' => 1000]])->wait(1);
    $p->script($this->slow);
    $p->script('document.querySelectorAll("main button[aria-pressed]")[2].click()');
    $p->wait(0.75)->screenshot(fullPage: false, filename: 'sk-library');
    $p = visit('/stories/'.$m[0]->slug, ['viewport' => ['width' => 1280, 'height' => 1000]])->wait(1);
    $p->script($this->slow);
    $p->script('[...document.querySelectorAll("[role=tab]")].find((t) => /Reviews/.test(t.innerText)).click(); document.querySelector("[role=tablist]").scrollIntoView()');
    $p->wait(0.75)->screenshot(fullPage: false, filename: 'sk-reviews');
    expect(1)->toBe(1);
});
test('admin', function () {
    App\Models\User::factory()->count(12)->create();
    $this->actingAs(App\Models\User::factory()->admin()->create());
    foreach ([1280 => 1000, 375 => 812] as $w => $h) {
        $p = visit('/admin/users', ['viewport' => ['width' => $w, 'height' => $h]])->wait(1);
        $p->script($this->slow);
        $p->script('const s = document.querySelector("main select"); s.value = [...s.options].at(-1).value; s.dispatchEvent(new Event("change", {bubbles: true})); true');
        $p->wait(0.75)->screenshot(fullPage: false, filename: 'sk-table-'.$w);
    }
    $p = visit('/admin', ['viewport' => ['width' => 1280, 'height' => 1400]])->wait(1);
    $p->script('document.querySelectorAll("[data-skeleton=chart]").forEach((e) => { e.parentElement.style.display = "block"; e.parentElement.previousElementSibling.style.visibility = "hidden"; })');
    $p->wait(0.7)->screenshot(fullPage: false, filename: 'sk-chart');
    expect(1)->toBe(1);
});
