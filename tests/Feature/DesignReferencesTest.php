<?php

test('the reference library is complete and carries no assets', function () {
    $dir = base_path('docs/design-references');
    $notes = collect(glob("{$dir}/*.md"))->reject(fn ($f) => basename($f) === 'README.md');
    $readme = (string) file_get_contents("{$dir}/README.md");

    expect($notes->count())->toBeGreaterThanOrEqual(12);

    foreach ($notes as $note) {
        expect((string) file_get_contents($note))->toMatch('/^URL: https:\/\/\S+$/m')->toMatch('/^Date: 2026-\d\d-\d\d$/m')
            ->toMatch('/^Pattern borrowed:/m')->toMatch('/^Why:/m')->toMatch('/^Screenshot: screenshots\/\S+\.png$/m')
            ->and($readme)->toContain(basename($note));
    }

    foreach (['Settings', 'Admin tables and dashboards', 'Reader controls', 'Streaming shelves'] as $group) {
        expect($readme)->toContain("## {$group}");
    }

    expect((string) file_get_contents(base_path('.gitignore')))->toContain('/docs/design-references/screenshots/')
        ->and(glob("{$dir}/*.{png,jpg,jpeg,svg,webp}", GLOB_BRACE))->toBe([]);
});
