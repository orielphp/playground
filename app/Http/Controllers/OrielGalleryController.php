<?php

namespace App\Http\Controllers;

use App\Pages\OrielGalleryPage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Oriel\Oriel\Notifications\Notification;
use Oriel\Oriel\Uploads\Rules\SignedUpload;
use Oriel\Oriel\Uploads\Upload;

/**
 * The gallery's own upload route and save. The upload validates before it stores a byte, so an
 * edited image from the editor meets exactly the rules a file from the disk does, and the field
 * is chosen from a whitelist, never trusted from the body.
 */
class OrielGalleryController extends Controller
{
    /** The disk each field is claimed onto, and the rules its file must pass first. */
    private const FIELDS = [
        'avatar' => ['disk' => 'public', 'rules' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:2048']],
        'photos' => ['disk' => 'public', 'rules' => ['image', 'mimes:png,jpg,jpeg,webp,gif', 'max:4096']],
        'banner' => ['disk' => 'public', 'rules' => ['image', 'mimes:png,jpg,jpeg,webp', 'max:4096', 'dimensions:ratio=16/9']],
        'contract' => ['disk' => 'local', 'rules' => ['mimes:pdf', 'mimetypes:application/pdf', 'max:2048']],
    ];

    public function upload(Request $request): JsonResponse
    {
        $field = $request->validate([
            'field' => ['required', 'string', Rule::in(array_keys(self::FIELDS))],
        ])['field'];

        $request->validate([
            'file' => ['required', 'file', ...self::FIELDS[$field]['rules']],
        ]);

        $file = $request->file('file');

        abort_unless($file !== null && ! is_array($file), 422);

        return response()->json(Upload::receive($file, $field)->toArray());
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'avatar' => ['nullable', new SignedUpload],
            'photos' => ['nullable', 'array', 'max:6'],
            'photos.*' => ['distinct', new SignedUpload],
            'banner' => ['nullable', new SignedUpload],
            'contract' => ['nullable', new SignedUpload],
        ]);

        $this->assertFilesPresent($data);

        $claimed = [];

        foreach (self::FIELDS as $field => $definition) {
            $tokens = $field === 'photos' ? ($data['photos'] ?? []) : array_filter([$data[$field] ?? null]);

            // A single field's directory holds its one file, so the old one goes when it is
            // replaced. A retained token claims to its own path, so an untouched field writes
            // nothing.
            $paths = array_values(array_map(
                static fn (mixed $token): string => Upload::claim((string) $token, $field, $definition['disk'], OrielGalleryPage::DIRECTORY.'/'.$field),
                $tokens,
            ));

            $disk = Storage::disk($definition['disk']);
            $paths = $this->inOrder($disk, OrielGalleryPage::DIRECTORY.'/'.$field, $paths, $field);

            foreach ($disk->files(OrielGalleryPage::DIRECTORY.'/'.$field) as $existing) {
                if (! in_array($existing, $paths, true)) {
                    $disk->delete($existing);
                }
            }

            $claimed = [...$claimed, ...$paths];
        }

        Notification::make()
            ->title('Gallery saved')
            ->body(count($claimed).' files')
            ->success()
            ->send();

        return back();
    }

    /**
     * Every token must still name a file before any is claimed, so a save that is going to be
     * refused has moved and deleted nothing and the reader's retry is not a 500.
     *
     * @param  array<string, mixed>  $data
     */
    private function assertFilesPresent(array $data): void
    {
        foreach (self::FIELDS as $field => $definition) {
            $tokens = $field === 'photos' ? ($data['photos'] ?? []) : array_filter([$data[$field] ?? null]);

            foreach ($tokens as $token) {
                $payload = Upload::verify((string) $token, $field);

                if ($payload !== null && ! Storage::disk($payload['d'])->exists($payload['p'])) {
                    throw ValidationException::withMessages([$field => 'A file is no longer there. Reload the page and try again.']);
                }
            }
        }
    }

    /**
     * Names the files by their position, so the order a reader arranged is the order the disk
     * lists them in. Two passes, because a file moving to a position another still holds would
     * otherwise be overwritten.
     *
     * @param  list<string>  $paths
     * @return list<string>
     *
     * @throws ValidationException when a retained token names a file the last save renamed away
     */
    private function inOrder(Filesystem $disk, string $directory, array $paths, string $field): array
    {
        foreach ($paths as $path) {
            if (! $disk->exists($path)) {
                throw ValidationException::withMessages([$field => 'A file is no longer there. Reload the page and try again.']);
            }
        }

        $staged = [];

        foreach ($paths as $index => $path) {
            $temporary = $directory.'/.staged-'.$index.'-'.basename($path);

            $disk->move($path, $temporary);
            $staged[] = $temporary;
        }

        $final = [];

        foreach ($staged as $index => $temporary) {
            $name = (string) preg_replace('/^(\.staged-\d+-)?(\d{2}-)?/', '', basename($temporary));
            $target = $directory.'/'.sprintf('%02d-%s', $index + 1, $name);

            $disk->move($temporary, $target);
            $final[] = $target;
        }

        return $final;
    }
}
