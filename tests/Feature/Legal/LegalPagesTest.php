<?php

use App\Legal\ThirdParties;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

/**
 * The page's own content, without the layout's head, scripts and footer.
 */
function legalMain(string $html): string
{
    preg_match('/<main\b.*?<\/main>/s', $html, $match);

    return $match[0] ?? '';
}

test('both pages are public, and signed-in readers are not redirected away', function (string $route) {
    $this->get(route($route))->assertOk()->assertSee('Bookflix');
    $this->actingAs(User::factory()->create())->get(route($route))->assertOk();
})->with(['legal.privacy', 'legal.terms']);

test('the pages have one h1, a title and a last-updated date from config', function (string $route, string $title) {
    $html = $this->get(route($route))->assertOk()->getContent();

    expect(htmlQuery($html, '//main//h1')->length)->toBe(1)
        ->and($html)->toMatch('/<title>\s*'.preg_quote($title, '/').'/')
        ->and(legalMain($html))->toContain(Carbon::parse(config('bookflix.legal.updated_at'))->format('j F Y'));
})->with([['legal.privacy', 'Privacy Policy'], ['legal.terms', 'Terms of Use']]);

test('the policy names every configured third party', function () {
    config([
        'bookflix.ai.enabled' => true, 'bookflix.ai.base_url' => 'https://llm.example.test/v1',
        'mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'smtp.example.test',
        'bookflix.reader.disk' => 's3', 'filesystems.disks.s3.driver' => 's3', 'filesystems.disks.s3.endpoint' => 'https://s3.example.test',
        'logging.channels.security.driver' => 'custom', 'logging.channels.security.url' => 'https://logs.example.test/loki/api/v1/push',
        'services.ml.url' => 'http://ml.internal.test:8001',
    ]);

    $html = legalMain($this->get(route('legal.privacy'))->assertOk()->getContent());

    foreach (['llm.example.test', 'smtp.example.test', 's3.example.test', 'logs.example.test', 'ml.internal.test'] as $host) {
        expect($html)->toContain($host);
    }

    foreach (ThirdParties::all() as $party) {
        expect($html)->toContain(e($party['name']));

        foreach ($party['hosts'] as $host) {
            expect($html)->toContain($host);
        }
    }
});

test('the policy says fonts are served by Bookflix and the CSP lets no outside font host in', function () {
    $response = $this->get(route('legal.privacy'));

    expect(legalMain($response->getContent()))->toContain('fonts');

    preg_match('/font-src ([^;]+)/', (string) $response->headers->get('Content-Security-Policy'), $match);
    expect(trim($match[1]))->toBe("'self' data:");
});

test('the AI section shows exactly the items the Settings panel shows', function () {
    config(['bookflix.ai.enabled' => true, 'bookflix.ai.base_url' => 'https://llm.example.test/v1']);

    $html = legalMain($this->get(route('legal.privacy'))->getContent());

    foreach (config('bookflix.legal.ai_sends') as $item) {
        expect($html)->toContain(e($item['feature']))->toContain(e($item['sends']));
    }

    expect($html)->toContain('llm.example.test')->toContain('answered by Bookflix itself, with a list of helplines');
});

test('with AI off the policy says no message leaves for an AI service', function () {
    config(['bookflix.ai.enabled' => false]);

    $html = legalMain($this->get(route('legal.privacy'))->getContent());

    expect($html)->toContain('AI features are switched off')
        ->not->toContain(e(config('bookflix.legal.ai_sends')[0]['sends']));
});

test('operator and contact appear when configured, and nothing placeholder-like shows when they are not', function () {
    config(['bookflix.legal.contact_email' => null]);

    foreach (['legal.privacy', 'legal.terms'] as $route) {
        $html = legalMain($this->get(route($route))->getContent());

        expect($html)->not->toContain('TODO')->not->toContain('mailto:')->not->toContain('null')->not->toContain('{{');
    }

    config(['bookflix.legal.operator_name' => 'Example Operator', 'bookflix.legal.contact_email' => 'privacy@example.test', 'bookflix.legal.hosting_provider' => 'Example Hosting']);

    $this->get(route('legal.privacy'))->assertSee('Example Operator')->assertSee('mailto:privacy@example.test', false)->assertSee('Example Hosting');
    $this->get(route('legal.terms'))->assertSee('Example Operator')->assertSee('mailto:privacy@example.test', false);
});

test('the policy covers each inventory group, export, uploads and deactivation, with figures from config', function () {
    config([
        'bookflix.exports.retention_days' => 9, 'bookflix.exports.link_hours' => 31, 'bookflix.reader.upload.quota_mb' => 4321,
        'bookflix.recommendations.retention_days' => 77, 'session.lifetime' => 95,
    ]);

    $html = legalMain($this->get(route('legal.privacy'))->getContent());

    foreach (config('bookflix.legal.collected') as $group) {
        expect($html)->toContain(e(__($group['title'])))->toContain(e(__($group['what']), false));
    }

    expect($html)->toContain('Export my data')->toContain(route('settings.edit').'#export')
        ->toContain('9 days')->toContain('31 hours')->toContain(Number::fileSize(4321 * 1048576, precision: 0))->toContain('77 days')->toContain('95 minutes')
        ->and(htmlQuery($html, '//*[@id="deactivation"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@id="uploads"]')->length)->toBe(1)
        ->and(htmlQuery($html, '//*[@id="ai"]')->length)->toBe(1);
});

test('the uploads section gives each format\'s size cap from config, MOBI and FB2 included', function () {
    config(['bookflix.reader.upload.epub_mb' => 11, 'bookflix.reader.upload.mobi_mb' => 22, 'bookflix.reader.upload.fb2_mb' => 33, 'bookflix.reader.upload.pdf_mb' => 44, 'bookflix.reader.upload.cbz_mb' => 55]);

    $section = htmlQuery(legalMain($this->get(route('legal.privacy'))->getContent()), '//*[@id="uploads"]')->item(0)?->textContent;

    expect($section)->toContain('11 MB for EPUB, 22 MB for MOBI and AZW3, 33 MB for FB2, 44 MB for PDF and 55 MB for comic archives');
});

test('the policy says what is kept on the device and in cookies', function () {
    $html = legalMain($this->get(route('legal.privacy'))->getContent());

    expect($html)->toContain('laravel_session')->toContain('XSRF-TOKEN')->toContain('remember_web')
        ->toContain('flux.appearance')->toContain('bookflix.reader.settings');
});

test('both pages give the published contact address by default', function (string $route) {
    $this->get(route($route))->assertSee('mailto:bookflixadmin@gmail.com', false);
})->with(['legal.privacy', 'legal.terms']);

test('the terms are under Philippine law, with the age rule and a liability limit the law allows', function () {
    $html = legalMain($this->get(route('legal.terms'))->getContent());

    expect(htmlQuery($html, '//*[@id="law"]')->length)->toBe(1)
        ->and($html)->toContain('laws of the Republic of the Philippines')->toContain('proper courts of the Philippines')
        ->toContain('Data Privacy Act of 2012')->toContain('Intellectual Property Code of the Philippines')
        ->toContain('18 or older')->toContain('parent or guardian')
        ->toContain('fraud, bad faith or gross negligence')
        ->toContain('you agree to them when you create an account');
});

test('the policy follows the Data Privacy Act: reasons, safety, data abroad, every right and the regulator', function () {
    config(['bookflix.privacy.deactivated_retention_days' => 41]);

    $html = legalMain($this->get(route('legal.privacy'))->getContent());

    foreach (['basis', 'security', 'rights'] as $id) {
        expect(htmlQuery($html, '//*[@id="'.$id.'"]')->length)->toBe(1);
    }

    expect($html)->toContain('Data Privacy Act of 2012')->toContain('Republic Act No. 10173')->toContain('National Privacy Commission')
        ->toContain('sensitive personal information')->toContain('within 72 hours')->toContain('outside the Philippines')
        ->toContain('href="https://privacy.gov.ph/"')->toContain('heirs or assigns');

    $rights = htmlQuery($html, '//*[@id="rights"]')->item(0)?->textContent ?? '';

    foreach (['To be told.', 'To get a copy.', 'To correct it.', 'To object.', 'To have it deleted or blocked.', 'To be compensated.', 'To complain.'] as $right) {
        expect($rights)->toContain($right);
    }

    expect($rights)->toContain('after 41 days')->toContain('bookflixadmin@gmail.com');
});

test('the terms say what may be uploaded, that AI answers can be wrong, and nothing about prices', function () {
    $html = legalMain($this->get(route('legal.terms'))->getContent());

    expect($html)->toContain('public domain')->toContain('sexualises minors')->toContain('can be wrong')
        ->toContain(route('legal.privacy'))
        ->not->toContain('subscription')->not->toContain('refund')->not->toContain('price');
});

test('legal pages carry no red', function (string $route) {
    expect(legalMain($this->get(route($route))->getContent()))->not->toContain('bg-brand')->not->toContain('text-brand');
})->with(['legal.privacy', 'legal.terms']);

test('the policy lists exactly the files the export job writes', function () {
    $source = (string) file_get_contents(app_path('Jobs/ExportUserData.php'));
    preg_match_all("/'([a-z-]+)\\.json'/", $source, $files);

    expect(collect($files[1])->unique()->sort()->values()->all())->toBe(collect([
        'profile', 'preferences', 'library', 'follows', 'collections', 'ratings', 'progress', 'bookmarks-and-notes', 'history', 'interactions', 'searches', 'reviews', 'reports', 'assistant-chats',
    ])->sort()->values()->all());

    expect(legalMain($this->get(route('legal.privacy'))->getContent()))
        ->toContain('your profile, preferences, library, followed series, collections, ratings, reading progress and history, bookmarks and notes, activity, searches, reviews, reports and Ask conversations');
});
