<?php
/*
	ReplicationTest.php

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

require_once __DIR__ . '/../../../support/Disks/Zfs/Replication.php';

const REPL_PREFIX = 'repl-0000abcd-';

//	newest first: two on Sunday 2027-01-03, one on Saturday, one on Monday 2026-12-28,
//	one on Sunday 2026-12-27 (the week before) and one in November
const REPL_STAMPS = ['20270103-120000','20270103-080000','20270102-120000','20261228-120000','20261227-120000','20261115-120000'];

//	fake zfs and dst for source tank/data and destination backup/data
const REPL_DATASETS = <<<'SH'
_source=tank/data _target=backup/data _prefix=repl-0000abcd- _exclude=""
_tmp=$( mktemp -d ) && trap 'rm -rf "${_tmp}"' EXIT
_log="${_tmp}/log"
zfs()
{
	case "$*" in
		*"-o name -S createtxg ${_source}") printf '%s\n' "${_source}@${_prefix}2" "${_source}@manual" "${_source}@${_prefix}1" ;;
		*"guid ${_source}@${_prefix}2") echo 222 ;;
		*"guid ${_source}@${_prefix}1") echo 111 ;;
		*"-r -t snapshot -o name,guid ${_source}")
			for _d in "" /a /a/b /c /cc; do printf '%s\t%s\n' "${_source}${_d}@s" "guid${_d}"; done ;;
		*) return 1 ;;
	esac
}
dst()
{
	case "$*" in
		*"-o name -S createtxg ${_target}") printf '%s\n' "${_target}@${_prefix}1" "${_target}@other" ;;
		*"-r -t snapshot -o name,guid ${_target}") printf '%s\t%s\n' "${_target}@s" guid "${_target}/a@s" other ;;
		*"receive_resume_token ${_target}")
			printf '%s\t%s\n' "${_target}" top "${_target}/a" - "${_target}/a/b" token-ab "${_target}/c" token-c "${_target}/cc" token-cc ;;
		*) return 1 ;;
	esac
}
SH;

it('reads a number of the task',function(string $setting,string $expected) {
	$fake = '_xpath=task; configxml_get() { case "$1" in task/number) echo 7 ;; task/text) echo "7; rm -rf /" ;; esac; }';
	expect(repl_sh(['number_value'],"$fake\nnumber_value $setting"))->toBe([$expected]);
})->with([['number','7'],['nothing','0'],['text','0']]);

it('expires the snapshots which no retention rule keeps',function(int $last,int $daily,int $weekly,int $monthly,array $expired) {
	$names = implode(' ',array_map(fn($stamp) => REPL_PREFIX . $stamp,REPL_STAMPS));
	$code = sprintf('_prefix=%s _keep=%d _daily=%d _weekly=%d _monthly=%d',REPL_PREFIX,$last,$daily,$weekly,$monthly);
	$result = repl_sh(['expired_snapshots'],"$code\nprintf '%s\\n' $names | expired_snapshots");
	expect($result)->toBe(array_map(fn($i) => REPL_PREFIX . REPL_STAMPS[$i],$expired));
})->with([
	'the newest one is always kept' => [0,0,0,0,[1,2,3,4,5]],
	'newest 3' => [3,0,0,0,[3,4,5]],
	'more than there are' => [20,0,0,0,[]],
	'2 days' => [0,2,0,0,[1,3,4,5]],
	'2 weeks, a week starts on Monday, across the new year' => [0,0,2,0,[1,2,3,5]],
	'3 months' => [0,0,0,3,[1,2,4]],
	'the rules add up' => [2,2,0,3,[4]],
]);

it('never expires snapshots of others',function() {
	$code = '_prefix=' . REPL_PREFIX . ' _keep=0 _daily=0 _weekly=0 _monthly=0';
	$names = 'manual repl-ffff0000-20260101-000000 ' . REPL_PREFIX . 'copy';
	expect(repl_sh(['expired_snapshots'],"$code\nprintf '%s\\n' $names | expired_snapshots"))->toBe([]);
});

it('lists only the snapshots of the task',function(string $function,array $expected) {
	expect(repl_sh([$function],REPL_DATASETS . "\n$function"))->toBe($expected);
})->with([
	'on the source' => ['own_snapshots',[REPL_PREFIX . '2',REPL_PREFIX . '1']],
	'on the destination' => ['destination_snapshots',[REPL_PREFIX . '1']],
]);

it('compares a common snapshot by guid, not by name',function(int $number,string $expected) {
	$code = REPL_DATASETS . "\n" . 'printf "%s\t%s\n" "${_target}@${_prefix}1" 111 "${_target}@${_prefix}2" 999 > "${_tmp}/destination"';
	expect(repl_sh(['is_common'],"$code\nis_common \${_prefix}$number && echo yes || echo no"))->toBe([$expected]);
})->with([[1,'yes'],[2,'no']]);

it('finds the descendants missing on the destination, parents first',function(string $exclude,array $expected) {
	$code = REPL_DATASETS . "\n_exclude=\"$exclude\"\nmissing_datasets s";
	expect(repl_sh(['missing_datasets'],$code))->toBe($expected);
})->with([
	'absent or different' => ['',['/a','/a/b','/c','/cc']],
	'excluded ones and their children are left out' => ['tank/data/a,tank/data/c',['/cc']],
]);

it('finds the descendants with an interrupted transfer',function(string $exclude,array $expected) {
	$code = REPL_DATASETS . "\n_exclude=\"$exclude\"\ninterrupted_datasets";
	expect(repl_sh(['interrupted_datasets'],$code))->toBe($expected);
})->with([
	'without the top dataset' => ['',["/a/b\ttoken-ab","/c\ttoken-c","/cc\ttoken-cc"]],
	'excluded ones are left out' => ['tank/data/c',["/a/b\ttoken-ab","/cc\ttoken-cc"]],
]);

it('writes the result of a run, but not of a check',function(string $mode,array $expected) {
	$code = "_mode=\"$mode\"; _status=\$( mktemp -u ); set_status failed \"two\nlines\"\n"
		. '[ -e "${_status}" ] && sed 1d "${_status}" && rm "${_status}"; :';
	expect(repl_sh(['set_status'],$code))->toBe($expected);
})->with([
	'run' => ['',['result=failed','message=two lines']],
	'check' => ['--test',[]],
]);

it('keeps the newest lines of the log file',function() {
	$code = '_logfile=$( mktemp ) _logfile_lines=3 _uuid=test; printf "%s\n" 1 2 3 4 5 > "${_logfile}"'
		. "\ntrim_log; cat \"\${_logfile}\"; rm \"\${_logfile}\"";
	expect(repl_sh(['trim_log'],$code))->toBe(['3','4','5']);
});

//	69 makes the retry loop run the task again, 1 ends it
it('tries only failures again which may go away',function(string $arguments,string $status) {
	$code = 'say() { :; }; notify() { :; }; _mode=""; _ZFS_REPLICATE_MSG=/dev/null'
		. "\n( fail $arguments ) >/dev/null 2>&1; echo \$?";
	expect(repl_sh(['fail'],$code))->toBe([$status]);
})->with([
	'network' => ['"connection reset" retry','69'],
	'refused key' => ['"root@nas: Permission denied (publickey)." retry','1'],
	'changed host key' => ['"Host key verification failed." retry','1'],
	'not marked for retry' => ['"source is not available"','1'],
]);

it('keeps the state of an interrupted transfer, recursive or not',function() {
	expect(repl_script())->toContain('dst_in /sbin/zfs receive -s -u -o readonly=on');
});

//	fakes for the functions which change the destination. zfs, say and fail only report what
//	they were asked to do, dst_in prints the command and what it was fed
const REPL_SENDING = <<<'SH'
_source=tank/data _target=backup/data _where=nas:backup/data _prefix=repl-0000abcd-
_base=${_prefix}2 _send="-R" _host=""
_tmp=$( mktemp -d ) && trap 'rm -rf "${_tmp}"' EXIT
_log="${_tmp}/log"
: > "${_tmp}/all_destination"
there=1 send_status=0 usable=0 toname="tank/data/a@repl-0000abcd-1"
say() { echo "say: $*"; }
fail() { echo "fail: $1${2:+ [$2]}"; exit 0; }
buffer() { cat; }
zfs()
{
	case "$1 $2" in
		"list -H") printf '%s\n' "tank/data/a@${_prefix}2" "tank/data/a@${_prefix}1" ;;
		"get -H") case "$7" in *1) echo 111 ;; *) echo 222 ;; esac ;;
		"send -n") printf '\ttoname = %s\n' "${toname}"; return ${usable} ;;
		*) echo "zfs $*" | tr -s ' '; return ${send_status} ;;
	esac
}
dst() { [ "$2" = list ] && return ${there}; echo "dst $*"; }
dst_in() { read -r _data; echo "$* < ${_data}"; }
SH;

it('completes a descendant of the destination',function(string $setup,array $expected) {
	$code = REPL_SENDING . "\n$setup\ncomplete_dataset /a";
	expect(repl_sh(['complete_dataset'],$code))->toBe($expected);
})->with([
	'in full if it is not there' => ['there=1',[
		'say: completing tank/data/a@repl-0000abcd-2 on nas:backup/data/a ',
		'/sbin/zfs receive -s -u backup/data/a < zfs send tank/data/a@repl-0000abcd-2',
	]],
	'since the newest common snapshot' => ['there=0; printf "%s\t%s\n" "backup/data/a@${_prefix}1" 111 > "${_tmp}/all_destination"',[
		'say: completing tank/data/a@repl-0000abcd-2 on nas:backup/data/a -i @repl-0000abcd-1',
		'/sbin/zfs receive -s -u backup/data/a < zfs send -i @repl-0000abcd-1 tank/data/a@repl-0000abcd-2',
	]],
	'raw if it is encrypted' => ['_send="-R -w"',[
		'say: completing tank/data/a@repl-0000abcd-2 on nas:backup/data/a ',
		'/sbin/zfs receive -s -u backup/data/a < zfs send -w tank/data/a@repl-0000abcd-2',
	]],
]);

it('does not send a descendant if it cannot do it safely',function(string $setup,string $dataset,string $expected) {
	$result = repl_sh(['complete_dataset'],REPL_SENDING . "\n$setup\ncomplete_dataset \"$dataset\"");
	expect(implode("\n",$result))->toContain($expected)->not->toContain('receive');
})->with([
	'it has diverged' => ['there=0','/a','has diverged from tank/data/a'],
	'the NAS does not answer' => ['there=255','/a','cannot connect to'],
	'a name which the other shell would split' => ['','/a b','cannot be sent on its own'],
]);

it('tries a failed transfer again',function(string $function,string $expected) {
	$result = repl_sh([$function],REPL_SENDING . "\nsend_status=1\n$function /a 1-abc");
	expect(end($result))->toContain($expected)->toEndWith('[retry]');
})->with([
	'of a descendant' => ['complete_dataset','completing the replication of tank/data/a'],
	'resumed' => ['resume_transfer','resuming the replication to nas:backup/data/a failed'],
]);

it('resumes an interrupted transfer',function() {
	expect(repl_sh(['resume_transfer'],REPL_SENDING . "\nresume_transfer /a 1-abc"))->toBe([
		'say: resuming tank/data/a@repl-0000abcd-1 to nas:backup/data/a',
		'/sbin/zfs receive -s -u backup/data/a < zfs send -t 1-abc',
	]);
});

it('discards the partial data if the snapshot is gone',function() {
	expect(repl_sh(['resume_transfer'],REPL_SENDING . "\nusable=1\nresume_transfer /a 1-abc"))->toBe([
		'say: discarding the partial receive of tank/data/a@repl-0000abcd-1 on nas:backup/data/a',
		'dst /sbin/zfs receive -A backup/data/a',
	]);
});

it('leaves a partial receive of others alone',function(string $setup,string $arguments,string $expected) {
	$result = repl_sh(['resume_transfer'],REPL_SENDING . "\nusable=1; $setup\nresume_transfer $arguments");
	expect($result)->toHaveCount(1)->and($result[0])->toContain($expected);
})->with([
	'a snapshot of another task' => ['toname=tank/data/a@manual','/a 1-abc','not from this task'],
	'another dataset' => ['toname=tank/other@repl-0000abcd-1','/a 1-abc','not from this task'],
	'a name which the other shell would split' => ['','"/a b" 1-abc','not from this task'],
	'a token with a command' => ['','/a "1;reboot"','invalid resume token'],
]);

it('limits the speed with mbuffer, if it is installed',function(string $setup,string $expected) {
	$code = '_tmp=$( mktemp -d ) && trap \'rm -rf "${_tmp}"\' EXIT' . "\n"
		. 'printf \'#!/bin/sh\ncat > /dev/null\necho "$*"\n\' > "${_tmp}/mbuffer"; chmod +x "${_tmp}/mbuffer"' . "\n"
		. "$setup\necho stream | buffer";
	expect(repl_sh(['buffer'],$code))->toBe([$expected]);
})->with([
	'not installed' => ['_mbuffer=/nonexistent _limit=0','stream'],
	'no limit' => ['_mbuffer="${_tmp}/mbuffer" _limit=0','-q -s 128k -m 64M'],
	'500 KiB/s' => ['_mbuffer="${_tmp}/mbuffer" _limit=500','-q -s 128k -m 64M -R 500k'],
]);

it('runs the commands of the destination where it is',function(string $host,array $expected) {
	$code = "_host=\"$host\" _ssh=fake_ssh\n"
		. "fake_ssh() { [ \"\$1\" = -n ] || cat > /dev/null; echo ssh \"\$@\"; }\n"	//	like ssh, it reads its input
		. "dst echo one\necho two | dst_in cat";
	expect(repl_sh(['dst','dst_in'],$code))->toBe($expected);
})->with([
	'this NAS' => ['',['one','two']],
	'another NAS, -n keeps ssh away from the input' => ['nas',['ssh -n nas echo one','ssh nas cat']],
]);

it('writes messages to the log file, but not those of a check',function(string $mode,array $expected) {
	$code = "logger() { :; }\n_mode=\"$mode\" _label=\"a -> b\" _tag=t _logfile=\$( mktemp )\n"
		. "say \"two\nlines\"\nsed 's/^[0-9-]* [0-9:]* /DATE /' \"\${_logfile}\"; rm \"\${_logfile}\"";
	expect(repl_sh(['say'],$code))->toBe($expected);
})->with([
	'run' => ['',['DATE a -> b: two lines']],
	'check' => ['--test',[]],
]);

it('reports a failure, by email if there is a recipient',function(string $recipient,array $expected) {
	$code = "say() { :; }; set_status() { echo \"status \$1\"; }; send_email() { echo \"email to \$1: \$3\"; }\n"
		. "configxml_get() { echo \"$recipient\"; }\nnotify broken 2>/dev/null";
	expect(repl_sh(['notify'],$code))->toBe($expected);
})->with([
	'with a recipient' => ['admin@example.org',['status failed','email to admin@example.org: broken']],
	'without one' => ['',['status failed']],
]);

//	the WebGUI starts the script without HOME, mbuffer then complains in every failure
it('gives mbuffer a home directory',function(string $setup,string $expected) {
	preg_match('/^HOME=.*\nexport HOME$/m',repl_script(),$match);
	expect(repl_sh([],"$setup\n" . ($match[0] ?? '') . "\nsh -c 'echo \"\$HOME\"'"))->toBe([$expected]);
})->with([
	'not set' => ['unset HOME','/root'],
	'already set' => ['HOME=/home/admin; export HOME','/home/admin'],
]);
