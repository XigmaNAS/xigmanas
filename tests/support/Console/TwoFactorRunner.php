<?php
/*
	TwoFactorRunner.php

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.

	Redistribution and use in source and binary forms, with or without
	modification, are permitted provided that the following conditions are met:

	1. Redistributions of source code must retain the above copyright notice, this
	   list of conditions and the following disclaimer.

	2. Redistributions in binary form must reproduce the above copyright notice,
	   this list of conditions and the following disclaimer in the documentation
	   and/or other materials provided with the distribution.

	THIS SOFTWARE IS PROVIDED BY THE COPYRIGHT HOLDERS AND CONTRIBUTORS "AS IS" AND
	ANY EXPRESS OR IMPLIED WARRANTIES, INCLUDING, BUT NOT LIMITED TO, THE IMPLIED
	WARRANTIES OF MERCHANTABILITY AND FITNESS FOR A PARTICULAR PURPOSE ARE
	DISCLAIMED. IN NO EVENT SHALL THE COPYRIGHT OWNER OR CONTRIBUTORS BE LIABLE FOR
	ANY DIRECT, INDIRECT, INCIDENTAL, SPECIAL, EXEMPLARY, OR CONSEQUENTIAL DAMAGES
	(INCLUDING, BUT NOT LIMITED TO, PROCUREMENT OF SUBSTITUTE GOODS OR SERVICES;
	LOSS OF USE, DATA, OR PROFITS; OR BUSINESS INTERRUPTION) HOWEVER CAUSED AND
	ON ANY THEORY OF LIABILITY, WHETHER IN CONTRACT, STRICT LIABILITY, OR TORT
	(INCLUDING NEGLIGENCE OR OTHERWISE) ARISING IN ANY WAY OUT OF THE USE OF THIS
	SOFTWARE, EVEN IF ADVISED OF THE POSSIBILITY OF SUCH DAMAGE.

	The views and conclusions contained in the software and documentation are those
	of the authors and should not be interpreted as representing official policies
	of XigmaNAS®, either expressed or implied.
*/

/*
 *	Started by two_factor_reset() in a process of its own: runs etc/rc.initial.totp with the
 *	real two-factor classes, the dialogs and the configuration are replaced.
 *	Arguments: source tree, work folder.
 */
[,$root,$work] = $argv;
$input = json_decode(file_get_contents("$work/input.json"),true);
$config = $input['config'];
$g = ['cf_conf_path' => $work,'varrun_path' => $work];
$calls = [];

function record(string $name,array $args) { $GLOBALS['calls'][] = [$name,$args]; }
//	the arguments are those of tui.inc: title, text, width, height and so on
function tui_display_message(...$args) { record('message',[$args[1]]); return 0; }
function tui_display_yesno(...$args) { record('yesno',[$args[0],$args[3] ?? true]); return $GLOBALS['input']['yesno']; }
function tui_display_menu($title,$menutitle,$width,$height,$menuheight,$items,&$value) {
	record('menu',$items);
	record('menu_box',[$title,$menutitle,$width,$height,$menuheight]);
	$value = $GLOBALS['input']['choice'];
	return ($value === null) ? 1 : 0;
}
function write_config() { record('write_config',[]); }
function write_log($message) { record('log',[$message]); }
//	there is no configuration partition to mount
function conf_mount_rw() { record('mount_rw',[]); }
function conf_mount_ro() { record('mount_ro',[]); }

//	the files the script requires are empty here
foreach(['autoload.php','config.inc','rc.inc','tui.inc','util.inc'] as $file):
	file_put_contents("$work/$file",'');
endforeach;
set_include_path($work);
foreach(['totpstate','totpvault','totp','totpaccount'] as $class):
	require_once "$root/etc/inc/common/$class.php";
endforeach;
register_shutdown_function(function() use ($work) {
	file_put_contents("$work/result.json",json_encode(['calls' => $GLOBALS['calls'],'config' => $GLOBALS['config']]));
});
require_once "$root/etc/rc.initial.totp";
