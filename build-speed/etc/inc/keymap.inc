<?php
/*
	keymap.inc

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

/**
 *	Keyboard layouts known by the vt(4) console.
 *	@return array [name => description], empty when the list is not available.
 */
function get_keymap_list() {
	$list = [];
	$lines = @file('/usr/share/vt/keymaps/INDEX.keymaps',FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
	foreach($lines ?: [] as $line):
		if(preg_match('/^([A-Za-z0-9._-]+)\.kbd:en:(.+)$/',$line,$matches)):
			$list[$matches[1]] = trim($matches[2]);
		endif;
	endforeach;
	asort($list);
	return $list;
}
/**
 *	Store the console keyboard layout and activate it.
 *	An empty name removes the setting.
 *	@param string $keymap Name of the layout, e.g. "fr".
 */
function set_console_keymap(string $keymap) {
	global $config;

	$previous = $config['system']['keymap'] ?? '';
	if($keymap === $previous):
		return;
	endif;
	if($keymap === ''):
		unset($config['system']['keymap']);
		write_config();
		mwexec('/usr/sbin/sysrc -x keymap');
		mwexec('/usr/sbin/kbdcontrol -l us < /dev/ttyv0');
	else:
		$config['system']['keymap'] = $keymap;
		write_config();
		mwexec(sprintf('/usr/sbin/sysrc keymap=%s',escapeshellarg($keymap)));
		mwexec(sprintf('/usr/sbin/kbdcontrol -l %s < /dev/ttyv0',escapeshellarg($keymap)));
	endif;
}
