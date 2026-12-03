<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Oriel\Oriel\Uploads\Upload;

/**
 * How the playground's records claim the upload tokens their forms post: one way for every
 * resource.
 *
 * A resource page saves in a transaction, so a file moved from the temporary store inside it stays
 * moved when the save is refused, and the reader's resubmit finds its token spent. The tokens are
 * therefore checked before the save and the moves happen after it commits. A token that names a
 * record (a retained one, minted on an edit form) is claimed at once, because that moves no file
 * and a token carried over from another record's form must refuse the save, not follow it.
 *
 * A token the claim refuses (forged, expired, spent, or another record's) is the field's
 * validation error, never a 500. Only a field the request posted is touched, so an update that
 * omits one leaves the stored file alone.
 */
final class UploadClaims
{
    /**
     * Saves through `$save` with the upload fields held back, then writes their claimed paths onto
     * the saved record once the save commits.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, array{0: string, 1: string, 2: bool}>  $fields  field => [disk, directory, multiple]
     * @param  Closure(array<string, mixed>): Model  $save
     */
    public static function save(array $data, array $fields, ?Model $record, Closure $save): Model
    {
        $held = [];

        foreach ($fields as $field => [$disk, $directory, $multiple]) {
            if (! array_key_exists($field, $data)) {
                continue;
            }

            $tokens = array_values(array_filter(Arr::wrap($data[$field]), static fn (mixed $token): bool => is_string($token) && $token !== ''));

            $held[$field] = [array_map(static fn (string $token): string|Closure => self::hold($token, $field, $disk, $directory, $record), $tokens), $multiple];

            unset($data[$field]);
        }

        $saved = $save($data);

        DB::afterCommit(static function () use ($saved, $held): void {
            $saved->update(array_map(static function (array $slots): mixed {
                $paths = array_map(static fn (string|Closure $slot): string => $slot instanceof Closure ? $slot() : $slot, $slots[0]);

                return $slots[1] ? $paths : ($paths[0] ?? null);
            }, $held));
        });

        return $saved;
    }

    /** The path a retained token stands for, or the closure that claims a pending one after the commit. */
    private static function hold(string $token, string $field, string $disk, string $directory, ?Model $record): string|Closure
    {
        $payload = Upload::verify($token, $field) ?? throw self::refused($field);

        // Only a pending token expires; a retained one moves no file.
        if (Upload::isRetained($token, $field)) {
            return self::claim($token, $field, $disk, $directory, $record);
        }

        // The move runs after the commit, where a pruned or already claimed file would refuse a saved record.
        Storage::disk($payload['d'])->exists($payload['p']) || throw self::refused($field);

        return static fn (): string => self::claim($token, $field, $disk, $directory, null);
    }

    private static function claim(string $token, string $field, string $disk, string $directory, ?Model $record): string
    {
        try {
            return Upload::claim($token, $field, $disk, $directory, $record);
        } catch (InvalidArgumentException) {
            throw self::refused($field);
        }
    }

    private static function refused(string $field): ValidationException
    {
        return ValidationException::withMessages([$field => __('oriel::validation.upload_invalid', ['attribute' => $field])]);
    }
}
