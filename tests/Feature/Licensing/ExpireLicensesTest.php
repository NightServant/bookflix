<?php

use App\Licensing\ExpireLicenses;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use App\Notifications\LicenseExpiringSoon;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Notification;

beforeEach(fn () => Notification::fake());

test('an expired licence unverifies its licensed sources and is handled once', function () {
    [$source, $media] = licensedSource(['ends_on' => today()->subDay()]);
    $open = ContentSource::factory()->for($media)->publicDomain()->verified()->ready()->create();

    expect(app(ExpireLicenses::class)->handle()['unpublished'])->toBe(1)
        ->and($source->fresh()->isVerified())->toBeFalse()
        ->and($open->fresh()->isVerified())->toBeTrue()
        ->and($media->licenses()->first()->expired_handled_at)->not->toBeNull()
        ->and(app(ExpireLicenses::class)->handle()['unpublished'])->toBe(0);
});

test('a licence is not expired on its last day', function () {
    [$source] = licensedSource(['ends_on' => today()]);

    app(ExpireLicenses::class)->handle();

    expect($source->fresh()->isVerified())->toBeTrue();
});

test('a story another active licence still covers stays published, and goes when that one ends too', function () {
    [$source, $media] = licensedSource(['ends_on' => today()->subDay()]);
    licenseFor($media, ['ends_on' => today()->addYear()]);

    app(ExpireLicenses::class)->handle();
    expect($source->fresh()->isVerified())->toBeTrue();

    $this->travelTo(today()->addYear()->addDay());
    app(ExpireLicenses::class)->handle();
    expect($source->fresh()->isVerified())->toBeFalse();
});

test('active admins are told once when a licence is within the warning window, and not before it', function () {
    $admins = User::factory()->admin()->count(2)->create();
    $others = [User::factory()->create(), User::factory()->admin()->deactivated()->create()];
    licenseFor(Media::factory()->create(), ['ends_on' => today()->addDays(21), 'approved_by' => null]);
    licenseFor(Media::factory()->create(), ['ends_on' => today()->addDays(22), 'approved_by' => null]);

    expect(app(ExpireLicenses::class)->handle()['warned'])->toBe(1);
    Notification::assertSentTo($admins, LicenseExpiringSoon::class);
    Notification::assertNotSentTo($others, LicenseExpiringSoon::class);

    app(ExpireLicenses::class)->handle();
    Notification::assertSentToTimes($admins->first(), LicenseExpiringSoon::class, 1);
});

test('the notice says who, when and how many, links to the licences and leaves the terms out', function () {
    $admin = User::factory()->admin()->create();
    $license = licenseFor(Media::factory()->create(), ['licensor' => 'Example Studio', 'ends_on' => '2027-03-05', 'revenue_terms' => 'secret split']);
    $notice = new LicenseExpiringSoon($license);
    $mail = $notice->toMail($admin);

    expect($notice->via($admin))->toBe(['mail', 'database'])
        ->and($mail->subject)->toBe('A licence ends on 5 March 2027: Example Studio')
        ->and($mail->actionUrl)->toBe(route('admin.licenses'))
        ->and((string) $mail->render())->toContain('1 story')->not->toContain('secret split')
        ->and($notice->toDatabase($admin))->toBe(['license_id' => $license->id, 'licensor' => 'Example Studio', 'ends_on' => '2027-03-05', 'stories' => 1]);
});

test('the command runs daily and says what it did', function () {
    licensedSource(['ends_on' => today()->subDay()]);

    $this->artisan('bookflix:expire-licenses')->expectsOutputToContain('Unpublished 1')->assertSuccessful();

    expect(collect(app(Schedule::class)->events())->first(fn ($event) => str_contains((string) $event->command, 'bookflix:expire-licenses'))?->expression)->toBe('10 1 * * *');
});
