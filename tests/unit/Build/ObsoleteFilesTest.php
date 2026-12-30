<?php

/*
 * ObsoleteFiles.inc: what an upgrade of a full or Root-on-ZFS installation removes.
 *
 * support/Build/shipped-files.txt remembers every file which a port has copied into the image,
 * nothing is removed from it. So a file which a port does not copy any more has to be in
 * ObsoleteFiles.inc. Add the files of a new or changed port with: UPDATE_SHIPPED=1 composer test
 */

require_once dirname(__DIR__, 2) . '/support/Build/InstalledFiles.php';

/** @return string[] the lines of a file, without the comments */
function list_of(string $file): array
{
    $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

    return array_values(array_filter($lines, fn ($line) => !str_starts_with($line, '#')));
}

function obsolete_files(): array
{
    return list_of(xigmanas_source() . '/etc/install/ObsoleteFiles.inc');
}

function shipped_files(): array
{
    $record = dirname(__DIR__, 2) . '/support/Build/shipped-files.txt';
    if (getenv('UPDATE_SHIPPED')) {
        $all = array_unique([...list_of($record), ...port_installed_files()]);
        sort($all, SORT_STRING);
        file_put_contents($record, implode("\n", $all) . "\n");
    }

    return list_of($record);
}

/** True when the file or one of its folders is in the list. */
function is_obsolete(string $file, array $obsolete): bool
{
    for (; $file !== '.' && $file !== ''; $file = dirname($file)) {
        if (isset($obsolete[$file])) {
            return true;
        }
    }

    return false;
}

it('has a record of every file which the ports copy into the image', function () {
    $recorded = shipped_files();
    $new = array_values(array_diff(port_installed_files(), $recorded));

    expect($new)->toBe([], 'New files in the ports, record them: UPDATE_SHIPPED=1 composer test');
});

it('removes on upgrade every file which the ports do not copy any more', function () {
    $obsolete = array_flip(obsolete_files());
    $gone = array_values(array_filter(
        array_diff(shipped_files(), port_installed_files()),
        fn ($file) => !is_obsolete($file, $obsolete),
    ));

    expect($gone)->toBe([], 'Add these files to etc/install/ObsoleteFiles.inc');
});

it('does not remove a file which a port still copies', function () {
    expect(array_values(array_intersect(obsolete_files(), port_installed_files())))->toBe([]);
});

it('lists paths relative to the root, one per line', function () {
    // upgrade.sh splits the file into words and appends each one to the root
    expect(obsolete_files())->not->toBeEmpty()->each->toMatch('~^[^/\s*?][^\s*?]*$~');
});

it('lists each path once', function () {
    expect(array_values(array_diff_assoc(obsolete_files(), array_unique(obsolete_files()))))->toBe([]);
});

it('keeps the libraries of OpenSSL which lighttpd uses on FreeBSD 14', function (string $file) {
    expect(is_obsolete($file, array_flip(obsolete_files())))->toBeFalse();
})->with(['usr/local/lib/libssl.so.17', 'usr/local/lib/libcrypto.so.17']);
