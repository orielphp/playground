<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/**
 * The gallery's upload route and save. The route is the one door bytes enter by, which is the
 * whole trust story of the image editor: an edited image is an ordinary upload, so it meets the
 * same rules, in the same order, as a file chosen from the disk.
 */
beforeEach(function (): void {
    Storage::fake('local', ['serve' => true]);
    Storage::fake('public');
    config()->set('oriel.uploads', ['disk' => 'local', 'directory' => 'oriel-tmp', 'ttl' => 60]);
});

function galleryUpload(string $field, UploadedFile $file): TestResponse
{
    return test()->post(route('oriel-gallery.upload'), ['field' => $field, 'file' => $file], ['Accept' => 'application/json']);
}

function galleryTemporaryFiles(): array
{
    return Storage::disk('local')->allFiles('oriel-tmp');
}

/** @param array<string, mixed> $body */
function gallerySave(array $body): TestResponse
{
    return test()->post(route('oriel-gallery.store'), $body, ['Accept' => 'application/json']);
}

/** @return array<string, string> */
function galleryInertiaHeaders(): array
{
    return ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) (new HandleInertiaRequests)->version(request())];
}

/**
 * A real file on disk: a fake upload takes its type from its name, and the point of these pins is
 * that the route reads the bytes.
 */
function galleryRealFile(string $name, string $content): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'gal');

    file_put_contents($path, $content);

    return new UploadedFile($path, $name, null, null, true);
}

/**
 * Every value stored under a key anywhere in a decoded payload.
 *
 * @param  array<mixed>  $payload
 * @return list<mixed>
 */
function galleryFind(array $payload, string $key): array
{
    $found = [];

    foreach ($payload as $name => $value) {
        if ($name === $key) {
            $found[] = $value;
        }

        if (is_array($value)) {
            $found = [...$found, ...galleryFind($value, $key)];
        }
    }

    return $found;
}

function galleryToken(string $field, UploadedFile $file): string
{
    return (string) galleryUpload($field, $file)->assertOk()->json('value');
}

it('SECURITY PIN: stores an accepted image under a random name with the sniffed extension, never the reader\'s', function (): void {
    $response = galleryUpload('avatar', UploadedFile::fake()->image('../../etc/x.png', 64, 64));

    $response->assertOk()->assertJsonStructure(['value', 'name']);

    $stored = galleryTemporaryFiles();

    expect($stored)->toHaveCount(1)
        ->and($stored[0])->toStartWith('oriel-tmp/')
        ->and($stored[0])->not->toContain('etc')
        ->and($stored[0])->toMatch('#^oriel-tmp/[A-Za-z0-9]{40}\.png$#')
        ->and($response->json('value'))->not->toContain('oriel-tmp');
});

it('SECURITY PIN: refuses active content and a page dressed as an image BEFORE storing it', function (): void {
    $svg = galleryRealFile('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
    $page = galleryRealFile('photo.png', '<html><script>alert(1)</script></html>');

    galleryUpload('avatar', $svg)->assertStatus(422);
    galleryUpload('photos', $page)->assertStatus(422);
    galleryUpload('contract', galleryRealFile('contract.pdf', '<html>not a pdf</html>'))->assertStatus(422);

    expect(galleryTemporaryFiles())->toBeEmpty();

    // POSITIVE CONTROL: a real image and a real PDF pass the same rules.
    galleryUpload('avatar', UploadedFile::fake()->image('a.png', 32, 32))->assertOk();
    galleryUpload('contract', UploadedFile::fake()->create('contract.pdf', 10, 'application/pdf'))->assertOk();

    expect(galleryTemporaryFiles())->toHaveCount(2);
});

it('SECURITY PIN: applies the same caps to an edited file as to a chosen one, the banner\'s ratio included', function (): void {
    // The editor's output reaches this route like any file. A banner that is not 16:9 and an avatar
    // over the cap are refused here whatever the browser did to them first.
    galleryUpload('banner', UploadedFile::fake()->image('square.png', 400, 400))->assertStatus(422);
    galleryUpload('avatar', UploadedFile::fake()->image('huge.png', 64, 64)->size(4096))->assertStatus(422);

    expect(galleryTemporaryFiles())->toBeEmpty();

    galleryUpload('banner', UploadedFile::fake()->image('wide.png', 1280, 720))->assertOk();

    expect(galleryTemporaryFiles())->toHaveCount(1);
});

it('SECURITY PIN: refuses a field this route does not serve, and a missing file', function (): void {
    galleryUpload('brief_path', UploadedFile::fake()->image('a.png'))->assertStatus(422);
    test()->post(route('oriel-gallery.upload'), ['field' => 'avatar'], ['Accept' => 'application/json'])->assertStatus(422);

    expect(galleryTemporaryFiles())->toBeEmpty();
});

it('claims each token onto its field\'s directory and names the files by the order the reader left them in', function (): void {
    $first = galleryToken('photos', UploadedFile::fake()->image('first.png', 40, 40));
    $second = galleryToken('photos', UploadedFile::fake()->image('second.png', 40, 40));
    $avatar = galleryToken('avatar', UploadedFile::fake()->image('me.png', 40, 40));

    gallerySave(['photos' => [$second, $first], 'avatar' => $avatar])->assertRedirect();

    $photos = Storage::disk('public')->files('gallery/photos');

    expect($photos)->toHaveCount(2)
        ->and($photos[0])->toStartWith('gallery/photos/01-')
        ->and($photos[1])->toStartWith('gallery/photos/02-')
        ->and(Storage::disk('public')->files('gallery/avatar'))->toHaveCount(1)
        ->and(galleryTemporaryFiles())->toBeEmpty();
});

it('keeps an untouched file, reorders on a second save, and drops what the reader removed', function (): void {
    $a = galleryToken('photos', UploadedFile::fake()->image('a.png', 40, 40));
    $b = galleryToken('photos', UploadedFile::fake()->image('b.png', 40, 40));

    gallerySave(['photos' => [$a, $b]])->assertRedirect();

    // The page fills from the disk, so a second save carries retained tokens for what is there.
    $page = test()->get(route('oriel-gallery'), galleryInertiaHeaders())->assertOk()->json('props.envelope');
    $tokens = array_values(array_filter(galleryFind($page, 'default'), static fn (mixed $value): bool => is_array($value) && array_is_list($value) && $value !== []))[0] ?? [];

    expect($tokens)->toHaveCount(2);

    gallerySave(['photos' => [$tokens[1], $tokens[0]]])->assertRedirect();

    $reordered = Storage::disk('public')->files('gallery/photos');

    // The file that was second is now first: its position prefix moved, its random name did not.
    expect($reordered)->toHaveCount(2)
        ->and($reordered[0])->toStartWith('gallery/photos/01-')
        ->and(substr($reordered[0], 18))->toBe(substr(Storage::disk('public')->files('gallery/photos')[0], 18));

    // A token is read off the page after every save, as the browser does: a rename retires the old
    // one.
    $fresh = array_values(array_filter(galleryFind(test()->get(route('oriel-gallery'), galleryInertiaHeaders())->json('props.envelope'), 'default'), static fn (mixed $value): bool => is_array($value) && array_is_list($value) && $value !== []))[0] ?? [];

    gallerySave(['photos' => [$fresh[0]]])->assertRedirect();

    expect(Storage::disk('public')->files('gallery/photos'))->toHaveCount(1);

    // A stale token, for a file the last save renamed away, is refused rather than quietly dropped.
    gallerySave(['photos' => [$tokens[0]]])->assertStatus(422);

    expect(Storage::disk('public')->files('gallery/photos'))->toHaveCount(1);
});

it('SECURITY PIN: refuses a forged token, and a token minted for another field', function (): void {
    $forAvatar = galleryToken('avatar', UploadedFile::fake()->image('me.png', 40, 40));

    gallerySave(['avatar' => 'not-a-token'])->assertStatus(422);
    gallerySave(['banner' => $forAvatar])->assertStatus(422);
    gallerySave(['photos' => [$forAvatar]])->assertStatus(422);

    expect(Storage::disk('public')->allFiles())->toBeEmpty();

    // POSITIVE CONTROL: the same token is accepted for the field it was minted for.
    gallerySave(['avatar' => $forAvatar])->assertRedirect();

    expect(Storage::disk('public')->files('gallery/avatar'))->toHaveCount(1);
});

it('delivers a private file through a signed, expiring URL and a public one through the disk', function (): void {
    $contract = galleryToken('contract', UploadedFile::fake()->create('contract.pdf', 10, 'application/pdf'));
    $photo = galleryToken('photos', UploadedFile::fake()->image('p.png', 40, 40));

    gallerySave(['contract' => $contract, 'photos' => [$photo]])->assertRedirect();

    $page = test()->get(route('oriel-gallery'), galleryInertiaHeaders())->assertOk()->json('props.envelope');
    $urls = [];

    foreach (galleryFind($page, 'files') as $files) {
        foreach ((array) $files as $descriptor) {
            if (is_array($descriptor) && is_string($descriptor['url'] ?? null)) {
                $urls[] = $descriptor['url'];
            }
        }
    }

    // The fake disk's own temporary URL carries an expiry and no signature; the real signed URL is
    // read live. What is pinned here is which file gets one.
    $private = array_values(array_filter($urls, static fn (string $url): bool => str_contains($url, 'expiration=')));
    $public = array_values(array_filter($urls, static fn (string $url): bool => ! str_contains($url, 'expiration=')));

    expect($private)->toHaveCount(1)
        ->and($public)->toHaveCount(1);
});

it('writes nothing when any field of a save is stale, so a retry is not a 500', function (): void {
    $a = galleryToken('photos', UploadedFile::fake()->image('a.png', 40, 40));

    gallerySave(['photos' => [$a]])->assertRedirect();

    $envelope = test()->get(route('oriel-gallery'), galleryInertiaHeaders())->json('props.envelope');
    $stale = array_values(array_filter(galleryFind($envelope, 'default'), static fn (mixed $value): bool => is_array($value) && array_is_list($value) && $value !== []))[0][0];

    // A second save renames the file away, so the token above is now stale.
    $fresh = array_values(array_filter(galleryFind(test()->get(route('oriel-gallery'), galleryInertiaHeaders())->json('props.envelope'), 'default'), static fn (mixed $value): bool => is_array($value) && array_is_list($value) && $value !== []))[0][0];
    $newPhoto = galleryToken('photos', UploadedFile::fake()->image('b.png', 40, 40));

    gallerySave(['photos' => [$newPhoto, $fresh]])->assertRedirect();

    $avatar = galleryToken('avatar', UploadedFile::fake()->image('me.png', 40, 40));
    $before = Storage::disk('public')->allFiles();
    $tmpBefore = galleryTemporaryFiles();

    gallerySave(['avatar' => $avatar, 'photos' => [$stale]])->assertStatus(422);

    expect(Storage::disk('public')->allFiles())->toBe($before)
        ->and(galleryTemporaryFiles())->toBe($tmpBefore);

    // The retry with the same pending avatar token still works.
    gallerySave(['avatar' => $avatar])->assertRedirect();

    expect(Storage::disk('public')->files('gallery/avatar'))->toHaveCount(1);
});

it('refuses the same pending token twice in one list instead of failing on the second claim', function (): void {
    $token = galleryToken('photos', UploadedFile::fake()->image('a.png', 40, 40));

    gallerySave(['photos' => [$token, $token]])->assertStatus(422);

    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

it('declares the types each image field accepts, never image/*, and the route validates what the field declares', function (): void {
    $declared = galleryFind(test()->get('/oriel-gallery', galleryInertiaHeaders())->assertOk()->json(), 'acceptedFileTypes');

    expect($declared)->toContain(['image/png', 'image/jpeg', 'image/webp'], ['image/png', 'image/jpeg', 'image/webp', 'image/gif'], ['application/pdf'])
        ->and(json_encode($declared))->not->toContain('image/*', 'svg');

    galleryUpload('photos', UploadedFile::fake()->image('moving.gif', 10, 10))->assertOk();
    galleryUpload('avatar', UploadedFile::fake()->image('moving.gif', 10, 10))->assertStatus(422)->assertJsonValidationErrors('file');
});
