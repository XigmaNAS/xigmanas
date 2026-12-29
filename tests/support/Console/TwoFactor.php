<?php
/*
	TwoFactor.php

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
 *	Runs the console entry "Reset Two-Factor Authentication".
 *	$choice is the tag selected in the menu (null: cancel), $yesno the answer (0: yes).
 */
function two_factor_reset(mixed $entries,?string $choice = null,int $yesno = 0) : array {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3);
	$work = sys_get_temp_dir() . '/two-factor-' . bin2hex(random_bytes(6));
	mkdir($work,0700,true);
	$config = ['system' => ['username' => 'admin','password' => 'hash'],'access' => ['totp' => $entries]];
	file_put_contents("$work/input.json",json_encode(['config' => $config,'choice' => $choice,'yesno' => $yesno]));
//	a block after failed logins
	file_put_contents("$work/totp_state.json",'{"fail":{"u:0":[1]}}');
	$process = proc_open([PHP_BINARY,__DIR__ . '/TwoFactorRunner.php',$root,$work],[1 => ['pipe','w'],2 => ['pipe','w']],$pipes);
	$output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
	$status = proc_close($process);
	$result = json_decode((string)@file_get_contents("$work/result.json"),true) ?? ['calls' => [],'config' => []];
	$result += ['status' => $status,'output' => $output,'blocked' => is_file("$work/totp_state.json")];
	exec('rm -rf ' . escapeshellarg($work));
	return $result;
}

/*
 *	The recorded calls of one function.
 */
function calls_of(array $result,string $name) : array {
	return array_column(array_values(array_filter($result['calls'],fn($c) => $c[0] === $name)),1);
}
