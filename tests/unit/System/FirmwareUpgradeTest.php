<?php
/*
	FirmwareUpgradeTest.php

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.
*/

/*
 *	A failed upgrade must not leave the WebGUI on "upgrade in progress" without a message.
 *	XIGMANAS_SRC selects another source tree than the one these tests are in.
 */
function firmware_source(string $file): string {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3);
	return str_replace("\r",'',file_get_contents("$root/$file"));
}

function run_failure_handler(int $status): array {
	preg_match('/^report_failure\(\) \{.*?^watch_failure\(\) \{.*?^\}/ms',firmware_source('etc/rc.firmware'),$match);
	$dir = sys_get_temp_dir() . '/fw' . bin2hex(random_bytes(4));
	mkdir($dir);
	touch("$dir/lock");
	$script = "FWLOCK=$dir/lock\nFWERROR=$dir/error\n" . ($match[0] ?? '') . "\nwatch_failure\nmsg='ERROR: broken'\nexit $status\n";
	file_put_contents("$dir/run.sh",$script);
	exec('sh ' . escapeshellarg("$dir/run.sh") . ' 2>&1');
	$result = [file_exists("$dir/lock"),file_exists("$dir/error") ? trim(file_get_contents("$dir/error")) : null];
	array_map('unlink',glob("$dir/*"));
	rmdir($dir);
	return $result;
}

it('removes the lock and keeps the reason when the upgrade fails',function() {
	expect(run_failure_handler(1))->toBe([false,'ERROR: broken']);
});

it('keeps the lock when the upgrade succeeds, the machine reboots',function() {
	expect(run_failure_handler(0))->toBe([true,null]);
});

it('watches both upgrade actions',function() {
	expect(preg_match_all('/^\t\twatch_failure$/m',firmware_source('etc/rc.firmware')))->toBe(2);
});

it('asks for root before the configuration is read',function() {
	$script = firmware_source('etc/rc.firmware');
	expect(strpos($script,'must be run as root'))->toBeInt()->toBeLessThan(strpos($script,'. /etc/configxml.subr'));
});

it('shows the reason on the firmware page',function() {
	expect(firmware_source('www/system_firmware.php'))->toContain('firmware.error');
});
