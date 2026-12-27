<?php

/*
 * Runs one function of build/functions.inc in a shell, inside an empty folder.
 * The rest of the file is not loaded: it needs the build environment.
 */

function build_function(string $name): string
{
    $src = getenv('XIGMANAS_SRC') ?: dirname(__DIR__, 2);
    $code = file_get_contents("$src/build/functions.inc");
    // from "name() {" to the first line with only "}"
    expect(preg_match('/^' . preg_quote($name, '/') . ' *\(\) *\{.*?^\}$/ms', $code, $m))->toBe(1);

    return $m[0];
}

/** An empty folder, removed at the end of the test run. */
function build_folder(): string
{
    $dir = sys_get_temp_dir() . '/build-' . bin2hex(random_bytes(6));
    mkdir($dir);
    register_shutdown_function(fn () => exec('rm -rf ' . escapeshellarg($dir)));

    return $dir;
}

/** @return array{status: int, output: list<string>} */
function build_shell(string $dir, string $script): array
{
    file_put_contents("$dir/script.sh", $script);
    exec('cd ' . escapeshellarg($dir) . ' && sh script.sh 2>&1', $output, $status);

    return ['status' => $status, 'output' => $output];
}
