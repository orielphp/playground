<?php

use Symfony\Component\Yaml\Yaml;

// npm is not watched.
it('watches only the composer packages and the GitHub Actions', function () {
    $ecosystems = array_column(Yaml::parseFile(base_path('.github/dependabot.yml'))['updates'], 'package-ecosystem');

    expect($ecosystems)->toBe(['github-actions', 'composer']);
});
