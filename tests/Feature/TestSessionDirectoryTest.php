<?php

use Illuminate\Support\Facades\File;

// The browser suite's and the save race test's teardown delete the session directory the test made, and only
// that one: a hook that failed before pointing the store elsewhere leaves storage's own sessions untouched.
it('deletes the temporary session directory and no other', function () {
    $made = temporarySessionDirectory();
    $other = sys_get_temp_dir().'/oriel-not-sessions-'.bin2hex(random_bytes(8));
    File::ensureDirectoryExists($other);

    config()->set('session.files', $other);
    deleteTemporarySessionDirectory();
    $otherSurvived = is_dir($other);
    File::deleteDirectory($other);

    config()->set('session.files', $made);
    deleteTemporarySessionDirectory();

    expect($otherSurvived)->toBeTrue()
        ->and(is_dir($made))->toBeFalse();
});
