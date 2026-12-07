<?php

/*
 * The F3 vetting notes and the owner's pilot runbook (Task 8.9): documentation the brief asks for. Nothing in them was fetched, and nothing in
 * them approves, enables or runs anything: every source waits for the owner.
 */

function vettingNotes(): string
{
    return (string) file_get_contents(base_path('docs/superpowers/plans/mp2-phase-8-vetting.md'));
}

function vettingSection(string $candidate): string
{
    return str(vettingNotes())->after("## {$candidate}\n")->before("\n## ")->toString();
}

test('every F3 and fmhy candidate has a vetting section, all pending owner approval', function (string $candidate) {
    expect(vettingNotes())->toContain("## {$candidate}\n");

    $section = vettingSection($candidate);

    foreach (['Official site', 'Machine-readable licence', 'Automation allowed', 'Jurisdictions', 'Owner approval', 'Conditions from the brief', 'Role'] as $field) {
        expect($section)->toContain("**{$field}:**");
    }

    expect($section)->toContain('**Owner approval:** pending owner approval')->not->toContain('approved on')
        ->and($section)->toMatch('/\*\*Role:\*\* (adapter|metadata only|vetting note only)\b/');
})->with([
    'Project Gutenberg', 'Standard Ebooks', 'Wikisource', 'Internet Archive', 'Faded Page', 'Unglue.it', 'OAPEN', 'OpenStax', 'LibreTexts',
    'Open Textbook Library', 'Wikibooks', 'Comic Book Plus', 'Digital Comic Museum', 'LibriVox', 'DPLA', 'Open Library', 'BookBrainz', 'ISFDB',
    'MangaUpdates', 'Baen Free Library', 'ManyBooks', 'Loyal Books', 'FreeBannedBooks', 'By the Fireplace', 'DigiLibraries', 'ExClassics',
    'Free-Programming-Books', 'Pepper&Carrot',
]);

test('the notes carry the brief\'s conditions where they matter most', function () {
    expect(vettingSection('Project Gutenberg'))->toContain('never crawl the site')
        ->and(vettingSection('Faded Page'))->toContain('public domain in Canada')->toContain('gate by jurisdiction or skip')
        ->and(vettingSection('Internet Archive'))->toContain('never controlled lending')
        ->and(vettingSection('Pepper&Carrot'))->toContain('only if Bookflix stays non-commercial')
        ->and(vettingSection('Open Library'))->toContain('no files')
        ->and(vettingSection('MangaUpdates'))->toContain('no files');

    foreach (['Baen Free Library', 'ManyBooks', 'Loyal Books', 'FreeBannedBooks', 'By the Fireplace', 'DigiLibraries', 'ExClassics', 'Free-Programming-Books'] as $candidate) {
        expect(vettingSection($candidate))->toContain('vet per title, not per site');
    }

    foreach (['Comic Book Plus', 'Digital Comic Museum'] as $comics) {
        expect(vettingSection($comics))->toContain('pilot candidate; if neither allows automated access, the pilot is Gutenberg and comics become admin-run manual imports (F5)');
    }
});

test('the notes say nothing was fetched and name no excluded site as a candidate', function () {
    $notes = vettingNotes();

    expect($notes)->toContain('unknown, owner to check')->toContain('Nothing was fetched');

    foreach (['Anna\'s Archive', 'Z-Library', 'Library Genesis', 'MangaFire', 'Toonily', 'GetComics'] as $excluded) {
        expect($notes)->not->toContain("## {$excluded}");
    }
});

test('the runbook never enables, approves or runs anything for the owner by itself', function () {
    $runbook = (string) file_get_contents(base_path('docs/superpowers/plans/mp2-phase-8-pilot-runbook.md'));

    expect($runbook)->toContain('harvest:approve')->toContain('HARVEST_ENABLED=true')->toContain('Owner approval')->toContain('stop')
        ->toContain('createdb bookflix_harvest')
        ->toContain('php artisan migrate --database=harvest --path=database/migrations/harvest')
        ->toContain('php artisan db:seed --class=HarvestSourceSeeder')
        ->toContain('php artisan horizon')
        ->toContain('max_files')
        ->toContain('The agent has not run any of this')
        ->not->toContain('migrate:fresh')
        ->not->toMatch('/HARVEST_SERVICE_TOKEN=\S/');
});
