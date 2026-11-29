<?php

use Symfony\Component\Yaml\Yaml;

// The renderer is linked from a sibling folder, which Dependabot's npm job cannot reach, so only Composer and the Actions are watched.
it('watches only the composer packages and the GitHub Actions', function () {
    $ecosystems = array_column(Yaml::parseFile(base_path('.github/dependabot.yml'))['updates'], 'package-ecosystem');

    expect($ecosystems)->toBe(['github-actions', 'composer']);
});
