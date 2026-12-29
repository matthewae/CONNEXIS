<?php

/**
 * Builds a release package for the hosting from the last commit: composer release
 *
 * Runs on a development machine only. The hosting has no Composer or Node.js, so the package
 * already contains the libraries and the built assets.
 */
$root = dirname(__DIR__, 2);
chdir($root);

const NOT_NEEDED = ['.ai', '.claude', '.editorconfig', '.env.example', '.gitattributes', '.gitignore', '.mcp.json', '.npmrc', '.styleci.yml', 'AGENTS.md', 'CLAUDE.md', 'boost.json', 'deptrac.yaml', 'docs', 'package-lock.json', 'package.json', 'phpstan.neon', 'phpunit.xml', 'resources/css', 'resources/fonts', 'resources/js', 'tests', 'vite.config.js'];

function stop(string $message): never
{
    fwrite(STDERR, $message.PHP_EOL);
    exit(1);
}

function run(string $command, ?string $folder = null): void
{
    echo "> {$command}\n";
    $process = proc_open($command, [STDIN, STDOUT, STDERR], $pipes, $folder);

    if ($process === false || proc_close($process) !== 0) {
        stop("Gagal menjalankan: {$command}");
    }
}

function remove(string $path): void
{
    if (is_dir($path) && ! is_link($path)) {
        foreach (array_diff(scandir($path), ['.', '..']) as $name) {
            remove("{$path}/{$name}");
        }

        rmdir($path);
    } elseif (file_exists($path)) {
        chmod($path, 0644);
        unlink($path);
    }
}

/**
 * @return iterable<string, SplFileInfo>
 */
function filesIn(string $folder): iterable
{
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, FilesystemIterator::SKIP_DOTS));

    foreach ($files as $file) {
        yield str_replace('\\', '/', substr($file->getPathname(), strlen($folder) + 1)) => $file;
    }
}

if (trim((string) shell_exec('git status --porcelain')) !== '') {
    stop('Masih ada perubahan yang belum di-commit. Paket dibuat dari commit terakhir, jadi commit dulu.');
}

$version = trim((string) shell_exec('git log -1 --format=%cd-%h --date=format:%Y%m%d --abbrev=7'));
$output = "{$root}/storage/app/rilis";
$build = sys_get_temp_dir()."/connexis-{$version}";
remove($build);
mkdir($build, 0755, true);
is_dir($output) || mkdir($output, 0755, true);

run('npm run build');
run('git archive --format=zip -o '.escapeshellarg("{$build}.src.zip").' HEAD');

$source = new ZipArchive;
$source->open("{$build}.src.zip") === true && $source->extractTo($build) && $source->close() || stop('Kode tidak bisa disalin.');
unlink("{$build}.src.zip");

// The class map still lists test folders of this project, so install before removing anything.
run('composer install --no-dev --no-interaction --no-progress --optimize-autoloader', $build);

foreach (NOT_NEEDED as $path) {
    remove("{$build}/{$path}");
}

foreach (filesIn("{$root}/public/build") as $name => $file) {
    is_dir(dirname("{$build}/public/build/{$name}")) || mkdir(dirname("{$build}/public/build/{$name}"), 0755, true);
    copy($file->getPathname(), "{$build}/public/build/{$name}");
}

file_put_contents("{$build}/VERSION", $version);

$path = "{$output}/connexis-{$version}.zip";
$zip = new ZipArchive;
$zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

foreach (filesIn($build) as $name => $file) {
    $zip->addFile($file->getPathname(), $name);
}

$zip->close() || stop('Paket tidak bisa ditulis.');
remove($build);
copy(__DIR__.'/pasang.sh', "{$output}/pasang.sh");

printf("\nPaket siap: storage/app/rilis/connexis-%s.zip (%.1f MB)\nUnggah bersama storage/app/rilis/pasang.sh ke folder utama hosting.\n", $version, filesize($path) / 1024 / 1024);
