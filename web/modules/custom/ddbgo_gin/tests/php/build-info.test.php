<?php

/**
 * @file
 * Test the status report in a CLI process with temporary build metadata.
 */

$check = static function (bool $ok, string $message): void {
  if (!$ok) {
    throw new RuntimeException($message);
  }
};
$report = static function (string $tag, string $branch, string $commit): string {
  putenv('APP_VERSION=' . $tag);
  putenv('APP_BRANCH=' . $branch);
  putenv('APP_COMMIT=' . $commit);
  $requirements = Drupal::moduleHandler()->invoke('ddbgo_gin', 'runtime_requirements');
  return (string) $requirements['ddbgo_gin']['value'];
};

$original = [];
foreach (['APP_REPOSITORY', 'APP_VERSION', 'APP_BRANCH', 'APP_COMMIT'] as $name) {
  $original[$name] = getenv($name);
}
try {
  $repository = 'https://git.example.org/team/fork';
  putenv('APP_REPOSITORY=' . $repository . '/');
  $sha = '0123456789abcdef0123456789abcdef01234567';
  $release = $report('v11.1.0', '', $sha);
  $check(str_contains($release, $repository . '/releases/tag/v11.1.0">v11.1.0</a>'), 'Link to the release in the configured repository');
  $check(str_contains($release, $repository . '/commit/' . $sha . '">0123456789ab</a>'), 'Use the full commit URL with a short label');

  $branch = $report('', 'test', $sha);
  $check(str_contains($branch, 'test') && !str_contains($branch, '/releases/') && str_contains($branch, '/commit/' . $sha), 'Branch builds have no release link');
  $commit = $report('', '', $sha);
  $check(substr_count($commit, '<a ') === 1 && str_contains($commit, '/commit/' . $sha), 'A commit alone identifies an untagged build');

  $tag = $report('rc/1&2', '', '');
  $check(str_contains($tag, '/releases/tag/rc%2F1%262">rc/1&amp;2</a>'), 'Encode URL components and escape labels separately');
  $check(str_contains($report('', '<demo>', ''), '&lt;demo&gt;'), 'Escape branch names');

  foreach (['', 'not a URL', 'file:///local/path', 'https://user@git.example.org/team/repo', 'https://git.example.org/team/repo?x=1'] as $url) {
    putenv('APP_REPOSITORY=' . $url);
    $plain = $report('v1&2', '', $sha);
    $check(!str_contains($plain, '<a ') && str_contains($plain, 'v1&amp;2') && str_contains($plain, '0123456789ab'), 'Keep escaped labels when links are unavailable');
  }

  $local = $report('', '', '');
  $check($local !== '' && !str_contains($local, '<a '), 'Local installs show a fallback without links');
  $check($report('unknown', '', 'invalid') === $local, 'Ignore missing tags and invalid hashes');
}
finally {
  foreach ($original as $name => $value) {
    putenv($value === FALSE ? $name : $name . '=' . $value);
  }
}

echo "PASS: release, branch, commit and local build information.\n";
