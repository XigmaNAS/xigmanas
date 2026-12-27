<?php

/*
 * The functions of build/functions.inc that create the images.
 */

require_once __DIR__ . '/../../support/Build/Functions.php';

const BUILD_IMAGES = ['embedded', 'usb', 'usb_gpt', 'iso', 'full'];

describe('create_checksum_file', function () {
    /** Runs it for revision 100 and returns the names in the checksum file. */
    function checksummed(array $files): array
    {
        $dir = build_folder();
        mkdir("$dir/out");
        array_map(fn ($file) => touch("$dir/out/$file"), $files);
        $run = build_shell($dir, implode("\n", [
            "XIGMANAS_ROOTDIR=$dir/out XIGMANAS_PRODUCTNAME=XigmaNAS XIGMANAS_XARCH=x64",
            'XIGMANAS_VERSION=14.5.0.5 XIGMANAS_REVISION=100',
            // only the names matter, and sha512 is not the same command on every system
            'sha512() { printf "%s\n" "$@"; }',
            build_function('create_checksum_file'),
            'create_checksum_file',
        ]));
        expect($run['status'])->toBe(0);

        return file("$dir/out/XigmaNAS-x64-14.5.0.5.100.SHA512-CHECKSUM", FILE_IGNORE_NEW_LINES);
    }

    $current = [
        'XigmaNAS-x64-LiveUSB-MBR-14.5.0.5.100.img.gz',
        'XigmaNAS-x64-embedded-14.5.0.5.100.img.xz',
        'XigmaNAS-x64-LiveCD-14.5.0.5.100.iso',
        'XigmaNAS-x64-full-14.5.0.5.100.txz',
    ];

    it('lists the images of the current revision', function () use ($current) {
        expect(checksummed($current))->toEqualCanonicalizing($current);
    });

    it('leaves out the images of other builds', function () use ($current) {
        $others = [
            'XigmaNAS-x64-full-14.5.0.5.99.txz',
            'XigmaNAS-x64-LiveCD-14.5.0.5.1100.iso',
            'XigmaNAS-x64-embedded-15.2.0.5.100.img.xz',
        ];
        expect(checksummed([...$current, ...$others]))->toEqualCanonicalizing($current);
    });

    it('writes an empty file when there are no images yet', function () {
        expect(checksummed([]))->toBe([]);
    });
});

describe('create_all_images', function () {
    /** Runs it with the five image functions replaced, $failing returns an error. */
    function all_images(string $failing = ''): array
    {
        $dir = build_folder();
        $stubs = array_map(fn ($image) => "create_$image() { "
            . "[ -d \"\$XIGMANAS_IMAGE_CACHE\" ] && echo 'run $image'; "
            . ($image === $failing ? 'return 1' : 'return 0') . '; }', BUILD_IMAGES);
        $run = build_shell($dir, implode("\n", [
            "XIGMANAS_WORKINGDIR=$dir XIGMANAS_PRODUCTNAME=XigmaNAS",
            ...$stubs,
            build_function('create_all_images'),
            'create_all_images',
        ]));
        $run['images'] = array_values(preg_grep('/^run /', $run['output']));
        $run['cache'] = is_dir("$dir/image-cache");

        return $run;
    }

    it('creates every image with a shared folder for the embedded image', function () {
        $run = all_images();
        expect($run['status'])->toBe(0)
            ->and($run['images'])->toBe(array_map(fn ($image) => "run $image", BUILD_IMAGES))
            ->and($run['cache'])->toBeFalse();
    });

    it('stops at the first image that fails and removes the shared folder', function () {
        $run = all_images('usb');
        expect($run['status'])->toBe(1)
            ->and($run['images'])->toBe(['run embedded', 'run usb'])
            ->and($run['cache'])->toBeFalse();
    });
});

describe('create_image', function () {
    /** Runs it with or without the files of an embedded image that was already created. */
    function image(bool $cached): array
    {
        $dir = build_folder();
        array_map(fn ($sub) => mkdir("$dir/$sub", 0777, true), ['rootfs/etc', 'work', 'cache']);
        if ($cached) {
            file_put_contents("$dir/cache/image.bin.xz", 'the embedded image');
        }
        $run = build_shell($dir, implode("\n", [
            "XIGMANAS_ROOTFS=$dir/rootfs XIGMANAS_WORKINGDIR=$dir/work XIGMANAS_TMPDIR=$dir/tmp",
            "XIGMANAS_IMAGE_CACHE=$dir/cache XIGMANAS_XARCH=x64 XIGMANAS_PRODUCTNAME=XigmaNAS",
            'XIGMANAS_VERSION=14.5.0.5 XIGMANAS_REVISION=100',
            // the first real step of a new image
            'create_mfsroot() { echo "new image"; exit 3; }',
            build_function('create_image'),
            'create_image',
        ]));
        $run['copy'] = @file_get_contents("$dir/work/image.bin.xz");

        return $run;
    }

    it('uses the embedded image that was already created', function () {
        $run = image(cached: true);
        expect($run['status'])->toBe(0)
            ->and($run['copy'])->toBe('the embedded image')
            ->and($run['output'])->not->toContain('new image');
    });

    it('creates the image when there is none yet', function () {
        $run = image(cached: false);
        expect($run['status'])->toBe(3)->and($run['output'])->toContain('new image');
    });
});

describe('tar_sorted', function () {
    it('writes the files sorted by name', function () {
        $dir = build_folder();
        mkdir("$dir/in/b", 0777, true);
        array_map(fn ($file) => touch("$dir/in/$file"), ['z', 'b/c', 'a', 'B']);
        $run = build_shell($dir, build_function('tar_sorted') . "\ntar_sorted in | tar -tf -");

        $names = array_map(fn ($name) => rtrim($name, "/"), $run["output"]);
        expect($names)->toBe([".", "./B", "./a", "./b", "./b/c", "./z"]);
    })->skip(! str_contains((string) shell_exec('tar --version'), 'bsdtar'), 'needs bsdtar, as on FreeBSD');
});
