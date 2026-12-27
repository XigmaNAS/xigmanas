<?php
/*
	ZfsReplicate.php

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
 *	Runs functions of etc/zfs_replicate.sh without ZFS or a running system. A test
 *	takes the functions it needs out of the script and runs them with sh, after the
 *	fake commands and variables it gives.
 *	XIGMANAS_SRC selects another source tree than the one these tests are in.
 */

function repl_script(): string {
	return file_get_contents((getenv('XIGMANAS_SRC') ?: dirname(__DIR__,2)) . '/etc/zfs_replicate.sh');
}

//	the source code of a function of the script
function repl_function(string $name): string {
	if(!preg_match('/^' . preg_quote($name,'/') . '\(\)\n\{.*?^\}$/ms',repl_script(),$match)):
		throw new \RuntimeException("function $name is not in the script");
	endif;
	return $match[0];
}

//	the script uses "set -o pipefail", the sh of FreeBSD has it, the dash of some Linux does not
function repl_shell(): array {
	static $shell = null;
	if(is_null($shell)):
		exec("sh -c 'set -o pipefail' 2>/dev/null",$output,$status);
		$shell = $status === 0 ? ['sh','-s'] : ['bash','--posix','-s'];
	endif;
	return $shell;
}

//	run $code with the functions of the script, returns the output lines
function repl_sh(array $functions,string $code): array {
	$script = implode("\n",array_map(repl_function(...),$functions)) . "\n" . $code . "\n";
	$process = proc_open(repl_shell(),[0 => ['pipe','r'],1 => ['pipe','w'],2 => ['pipe','w']],$pipes);
	fwrite($pipes[0],$script);
	fclose($pipes[0]);
	$out = stream_get_contents($pipes[1]);
	$err = stream_get_contents($pipes[2]);
	proc_close($process);
	if($err !== ''):
		throw new \RuntimeException($err);
	endif;
	return $out === '' ? [] : explode("\n",rtrim($out,"\n"));
}
