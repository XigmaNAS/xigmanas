<?php
/*
	WireguardModuleTest.php

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.
*/

/*
 *	WireGuard is not part of the image, an extension brings its kernel module. The kernel of
 *	the build host still has if_wg.ko, only the exclude list keeps it out of the images.
 *	XIGMANAS_SRC selects another source tree than the one these tests are in.
 */
function lines_of(string $file): array {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3);
	return file("$root/$file",FILE_IGNORE_NEW_LINES);
}

it('does not copy the WireGuard module into the images',function() {
	expect(lines_of('build/xigmanas.kmod.exclude'))->toContain('if_wg.ko');
});

it('removes the WireGuard module on an upgrade',function() {
	expect(lines_of('etc/install/ObsoleteFiles.inc'))->toContain('boot/kernel/if_wg.ko');
});

it('has no module list which asks for WireGuard',function() {
	expect(preg_grep('/if_wg/',lines_of('build/kernel-config/modules.files')))->toBeEmpty();
});
