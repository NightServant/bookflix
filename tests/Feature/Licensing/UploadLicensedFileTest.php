<?php

use App\Enums\AccessType;
use App\Enums\ContentFormat;
use App\Enums\ContentStatus;
use App\Licensing\UploadLicensedFile;
use App\Models\ContentLicense;
use App\Models\ContentSource;
use App\Models\Media;
use App\Models\User;
use App\Reader\ContentAccessGate;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    Storage::fake(ContentSource::disk());
    $this->admin = User::factory()->admin()->create();
    $this->media = Media::factory()->create();
    $this->license = licenseFor($this->media, ['licensor' => 'Example Studio']);
    $this->epub = fn () => UploadedFile::fake()->createWithContent('My Tale.epub', tinyEpub());
    $this->upload = fn (User $admin, ContentLicense $license, Media $media, ?UploadedFile $file = null) => app(UploadLicensedFile::class)->handle($admin, $license, $media, $file ?? ($this->epub)());
});

test('an admin uploads a licensed file for a story the licence covers, and readers in territory can open it', function () {
    $source = ($this->upload)($this->admin, $this->license, $this->media);

    expect($source)->access_type->toBe(AccessType::Licensed)->format->toBe(ContentFormat::Epub)->status->toBe(ContentStatus::Ready)
        ->verified_by->toBe($this->admin->id)->verified_at->not->toBeNull()->owner_user_id->toBeNull()
        ->rights_holder->toBe('Example Studio')->license->toBe("Licensed by Example Studio (licence #{$this->license->id})")
        ->storage_path->toStartWith("content/licensed/{$this->license->id}/")
        ->and(basename((string) $source->storage_path))->not->toContain('Tale')
        ->and((new ContentAccessGate)->allows(User::factory()->create(), $source->fresh('media')))->toBeTrue();
    Storage::disk(ContentSource::disk())->assertExists($source->storage_path);
});

test('a reader or a deactivated admin cannot upload a licensed file', function () {
    expect(fn () => ($this->upload)(User::factory()->create(), $this->license, $this->media))->toThrow(AuthorizationException::class)
        ->and(fn () => ($this->upload)(User::factory()->admin()->deactivated()->create(), $this->license, $this->media))->toThrow(AuthorizationException::class)
        ->and(ContentSource::count())->toBe(0);
});

test('a story outside the licence, an ended licence and a file that is no book are refused', function () {
    expect(fn () => ($this->upload)($this->admin, $this->license, Media::factory()->create()))->toThrow(ValidationException::class)
        ->and(fn () => ($this->upload)($this->admin, licenseFor($this->media, ['ends_on' => today()->subDay()]), $this->media))->toThrow(ValidationException::class)
        ->and(fn () => ($this->upload)($this->admin, $this->license, $this->media, UploadedFile::fake()->createWithContent('x.epub', 'hello')))->toThrow(ValidationException::class)
        ->and(ContentSource::count())->toBe(0)
        ->and(Storage::disk(ContentSource::disk())->allFiles())->toBe([]);
});
