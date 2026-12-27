<?php
/*
	PoolToolsTest.php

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

require_once __DIR__ . '/../../../support/Disks/Zfs/PoolToolsPage.php';

//	the commands of a request, and no PHP warning while running it
expect()->extend('toRun',function(string ...$commands) {
	expect($this->value->warnings)->toBe([])
		->and($this->value->commands)->toBe($commands);
	return $this;
});

const TANK = ['pool' => ['tank']];
const BOTH = ['pool' => ['tank','data']];
const DEV = ['pool' => ['tank'],'pooldev' => ['111']];

dataset('add to a pool',[
	'add.cache' => ['add.cache','cache','Select Cache Device','1'],
	'add.log' => ['add.log','log','Select Log Device','1'],
	'add.spare' => ['add.spare','spare','Select Spare Device','1N']
]);

describe('add cache, log or spare',function() {
	it('offers the pools and flags',function(string $act) {
		$r = zpool_request($act,2);
		expect($r->offeredPools())->toBe(['tank','data'])
			->and($r->arg('flags.choose','keys'))->toBe(['force','test'])
			->and($r->nextStep())->toBe(3)
			->and($r)->toRun();
	})->with('add to a pool');

	it('offers the new devices, without reserved and empty ones',function(string $act,string $word,string $title,string $format) {
		$r = zpool_request($act,3,TANK);
		expect($r->titles())->toContain($title)
			->and($r->arg('render_newdev_edit','format'))->toBe($format)
			->and(array_column($r->arg('render_newdev_edit','a_items'),'name'))->toBe(['ada2','ada3'])
			->and($r->nextStep())->toBe(4);
	})->with('add to a pool');

	it('runs zpool add',function(string $act,string $word) {
		$r = zpool_request($act,4,TANK + ['newdev' => ['ada2','ada3'],'flag' => ['test','force']]);
		expect($r)->toRun("zpool add -n -f 'tank' $word 'ada2' 'ada3'")
			->and($r->results())->toBe([0])
			->and($r->nextStep())->toBe(1);
	})->with('add to a pool');

	it('runs nothing without a device',function(string $act) {
		$r = zpool_request($act,4,TANK + ['newdev' => ['ada2']],failing: ['render_newdev_view']);
		expect($r)->toRun()->and($r->results())->toBe([15]);
	})->with('add to a pool');
});

describe('add data',function() {
	it('offers the unused virtual devices',function() {
		$r = zpool_request('add.data',3,TANK);
		expect(array_column($r->arg('render_newvdev_edit','a_items'),'name'))->toBe(['vd_mirror','vd_stripe']);
	});
	it('runs zpool add with the devices of the vdev',function(array $post,string $command) {
		expect(zpool_request('add.data',4,TANK + $post))->toRun($command);
	})->with([
		'mirror' => [['newvdev' => ['vd_mirror']],"zpool add 'tank' mirror /dev/ada6 /dev/ada7"],
		'stripe, forced' => [['newvdev' => ['vd_stripe'],'flag' => ['force']],"zpool add -f 'tank' /dev/ada5"]
	]);
	it('rejects an unknown vdev',function() {
		$r = zpool_request('add.data',4,TANK + ['newvdev' => ['nope']]);
		expect($r)->toRun()->and($r->results())->toBe([15]);
	});
});

dataset('attach',[
	'attach.data' => ['attach.data','get_pools_for_attach_data',['force','resilver.sequential','resilver.wait'],'get_pool_devices_for_attach_data',true],
	'attach.log' => ['attach.log','get_pools_for_attach_log',['force'],'get_pool_devices_for_attach_log',false]
]);

describe('attach',function() {
	it('offers the pools, flags and devices',function(string $act,string $pools,array $flags,string $devices,bool $check) {
		$r = zpool_request($act,2);
		expect($r->offeredPools())->toBe([$pools])
			->and($r->arg('flags.choose','keys'))->toBe($flags);
		$r = zpool_request($act,3,TANK);
		expect($r->devicesFrom())->toBe($devices)
			->and($r->arg('render_pooldev_edit','check_not_present'))->toBe($check)
			->and($r->times('zpool.set_poolname_filter'))->toBe(2);
	})->with('attach');

	it('runs zpool attach with the flags of the activity',function(string $act,string $command) {
		$post = DEV + ['newdev' => ['ada2'],'flag' => ['resilver.wait','force','resilver.sequential']];
		expect(zpool_request($act,4,$post))->toRun($command);
	})->with([
		'attach.data' => ['attach.data',"zpool attach -w -f -s 'tank' '111' 'ada2'"],
		'attach.log' => ['attach.log',"zpool attach -f 'tank' '111' 'ada2'"]
	]);

	it('runs nothing when something is missing',function(string $act,string $missing) {
		expect(zpool_request($act,4,DEV + ['newdev' => ['ada2']],failing: [$missing]))->toRun();
	})->with(['attach.data','attach.log'])->with(['render_pool_view','render_pooldev_view','render_newdev_view']);
});

dataset('one device of a pool',[
	'detach.data' => ['detach.data','detach','get_pools_with_mirrored_data_devices','get_mirrored_data_devices',true,'Select Data Device'],
	'detach.log' => ['detach.log','detach','get_pools_with_mirrored_log_devices','get_mirrored_log_devices',false,'Select Log Device'],
	'offline' => ['offline','offline','get_pools_for_offline_data','get_pool_devices_for_offline_data',true,'Select Device'],
	'remove.cache' => ['remove.cache','remove','get_pools_with_single_cache_devices','get_single_cache_devices',false,'Select Cache Device'],
	'remove.log' => ['remove.log','remove','get_pools_with_single_log_devices','get_single_log_devices',false,'Select Log Device'],
	'remove.spare' => ['remove.spare','remove','get_pools_with_single_spare_devices','get_single_spare_devices',false,'Select Spare Device']
]);

describe('detach, offline and remove',function() {
	it('offers the pools and their devices',function(string $act,string $sub,string $pools,string $devices,bool $check,string $title) {
		$r = zpool_request($act,2);
		expect($r->offeredPools())->toBe([$pools])->and($r->nextStep())->toBe(3);
		$r = zpool_request($act,3,TANK);
		expect($r->titles())->toContain($title)
			->and($r->devicesFrom())->toBe($devices)
			->and($r->arg('render_pooldev_edit','check_not_present'))->toBe($check)
			->and($r->times('render_zpool_status'))->toBe(1)
			->and($r)->toRun();
	})->with('one device of a pool');

	it('runs the command for the device',function(string $act,string $sub,string $pools,string $devices) {
		$r = zpool_request($act,4,DEV);
		expect($r)->toRun("zpool $sub 'tank' '111'")
			->and($r->arg('render_pooldev_view','data_devices')['111']['from'])->toBe($devices);
	})->with('one device of a pool');

	it('runs nothing without a device',function(string $act) {
		$r = zpool_request($act,4,DEV,failing: ['render_pooldev_view']);
		expect($r)->toRun()->and($r->results())->toBe([15]);
	})->with('one device of a pool');
});

describe('clear and trim',function() {
	it('offers all devices, none required',function(string $act,bool $check) {
		$r = zpool_request($act,3,TANK);
		expect($r->devicesFrom())->toBe('get_all_data_devices')
			->and($r->arg('render_pooldev_edit','format'))->toBe('0')
			->and($r->arg('render_pooldev_edit','check_not_present'))->toBe($check);
	})->with(['clear' => ['clear',true],'trim' => ['trim',false]]);

	it('runs on the pool or on the selected devices',function(string $act) {
		expect(zpool_request($act,4,TANK))->toRun("zpool $act 'tank'")
			->and(zpool_request($act,4,TANK + ['pooldev' => ['111','222']]))->toRun("zpool $act 'tank' '111' '222'")
			->and(zpool_request($act,4,TANK,failing: ['render_pool_view']))->toRun();
	})->with(['clear','trim']);
});

dataset('every selected pool',[
	'destroy' => ['destroy','-f ','Select Pool'],
	'export' => ['export','-f ','Select Pools'],
	'reguid' => ['reguid','','Select Pool']
]);

describe('destroy, export and reguid',function() {
	it('lets several pools be selected',function(string $act,string $force,string $title) {
		$r = zpool_request($act,2);
		expect($r->arg('render_pool_edit','format'))->toBe('1N')
			->and($r->titles())->toContain($title)
			->and($r)->toRun();
	})->with('every selected pool');

	it('runs once for every pool',function(string $act,string $force) {
		$r = zpool_request($act,3,BOTH + ['flag' => ['force']]);
		expect($r)->toRun("zpool $act {$force}'tank'","zpool $act {$force}'data'")
			->and($r->results())->toBe([0,0]);
	})->with('every selected pool');

	it('runs nothing without a pool',function(string $act) {
		$r = zpool_request($act,3,BOTH,failing: ['render_pool_view']);
		expect($r)->toRun()->and($r->results())->toBe([15]);
	})->with('every selected pool');
});

it('shows the history',function(array $post,string $command) {
	expect(zpool_request('history',3,$post))->toRun($command);
})->with([
	'no pool' => [[],'zpool history'],
	'all pools' => [BOTH,'zpool history'],
	'one pool' => [TANK,"zpool history 'tank'"]
]);

describe('import',function() {
	it('offers the flags of the existing directories',function(string $act,array $flags) {
		expect(zpool_request($act,2)->arg('flags.choose','keys'))->toBe($flags);
	})->with([
		'import' => ['import',['force','gptlabel','diskid','devlabel','import.autoexpand','import.readonly','destroyed.pools']],
		'importlist' => ['importlist',['gptlabel','diskid','devlabel','destroyed.pools']]
	]);
	it('runs zpool import',function(string $act,array $flags,string $command) {
		expect(zpool_request($act,3,$flags ? ['flag' => $flags] : []))->toRun($command);
	})->with([
		'import all' => ['import',[],'zpool import -a'],
		'import with options' => ['import',['gptlabel','import.readonly','force','import.autoexpand'],'zpool import -d /dev/gpt -o readonly=on -f -o autoexpand=on -a'],
		'import destroyed' => ['import',['destroyed.pools'],'zpool import -f -D -a'],
		'import destroyed, forced' => ['import',['force','destroyed.pools'],'zpool import -f -D -a'],
		'missing directory left out' => ['import',['gptid','devlabel'],'zpool import -d /dev -a'],
		'list' => ['importlist',[],'zpool import'],
		'list destroyed' => ['importlist',['destroyed.pools','diskid','force','import.readonly'],'zpool import -D -d /dev/diskid']
	]);
});

describe('labelclear',function() {
	it('clears the full path of the device',function(array $post,string $command) {
		expect(zpool_request('labelclear',3,$post))->toRun($command);
	})->with([
		'name' => [['newdev' => ['ada2']],"zpool labelclear '/dev/ada2'"],
		'path, forced' => [['newdev' => ['/dev/gpt/x'],'flag' => ['force']],"zpool labelclear -f '/dev/gpt/x'"]
	]);
	it('runs nothing without a device',function() {
		expect(zpool_request('labelclear',3,['newdev' => ['ada2']],failing: ['render_newdev_view']))->toRun();
	});
});

describe('online',function() {
	it('offers the offline devices',function() {
		expect(zpool_request('online',3,TANK)->devicesFrom())->toBe('get_pool_devices_for_online_data');
	});
	it('uses the device path when it is known, not the GUID',function(array $post,string $command) {
		expect(zpool_request('online',4,$post))->toRun($command);
	})->with([
		'known path, expanded' => [DEV + ['flag' => ['expand']],"zpool online -e 'tank' 'ada1p1'"],
		'no path' => [TANK + ['pooldev' => ['222']],"zpool online 'tank' '222'"],
		'unknown device' => [TANK + ['pooldev' => ['ada4']],"zpool online 'tank' 'ada4'"]
	]);
});

describe('replace',function() {
	it('offers the devices and the spares of the pool',function() {
		$r = zpool_request('replace',3,TANK);
		expect($r->devicesFrom())->toBe('get_pool_devices_for_replace_data')
			->and($r->arg('geom.provider','name'))->toBe('ada9');
	});
	it('replaces in place or with a new device',function(array $post,string $command) {
		expect(zpool_request('replace',4,$post))->toRun($command);
	})->with([
		'in place' => [DEV,"zpool replace 'tank' '111'"],
		'new device, all flags' => [DEV + ['newdev' => ['ada2'],'flag' => ['force','resilver.sequential','resilver.wait']],"zpool replace -f -s -w 'tank' '111' 'ada2'"]
	]);
	it('runs nothing when the new device is not valid',function() {
		expect(zpool_request('replace',4,DEV + ['newdev' => ['ada2']],failing: ['render_newdev_view']))->toRun();
	});
});

describe('scrub',function() {
	it('offers start and stop',function() {
		$r = zpool_request('scrub',2);
		expect(array_keys($r->arg('render_selector_radio','a_option')))->toBe(['start','stop'])->and($r)->toRun();
	});
	it('starts and stops',function(string $option,array $commands) {
		expect(zpool_request('scrub',3,TANK + ['option' => $option]))->toRun(...$commands);
	})->with([
		'start' => ['start',["zpool scrub 'tank'"]],
		'stop' => ['stop',["zpool scrub -s 'tank'"]],
		'unknown option' => ['x',[]]
	]);
});

describe('upgrade and encryption feature',function() {
	it('lists the features without a pool, upgrades the selected ones',function() {
		expect(zpool_request('upgrade',3))->toRun('zpool upgrade -v')
			->and(zpool_request('upgrade',3,BOTH))->toRun("zpool upgrade 'tank'","zpool upgrade 'data'");
	});
	it('enables the four features of encryption',function() {
		$commands = array_map(fn($f) => "zpool set feature@$f=enabled 'tank'",['extensible_dataset','bookmarks','bookmark_v2','encryption']);
		expect(zpool_request('enable.encryption',3,TANK))->toRun(...$commands)
			->and(zpool_request('enable.encryption',3))->toRun();
	});
});

describe('every activity',function() {
	it('reports the error of zpool',function() {
		expect(zpool_request('clear',4,TANK,exit: 2)->results())->toBe([2])
			->and(zpool_request('reguid',3,BOTH,exit: 1)->results())->toBe([1,1]);
	});
	it('escapes the pool name',function() {
		expect(zpool_request('clear',4,['pool' => ["ta'nk; reboot"]]))->toRun("zpool clear 'ta'\\''nk; reboot'");
	});
	it('goes back to the command page when unknown',function() {
		$r = zpool_request('nothing',3);
		expect($r)->toRun()->and($r->times('render_selector_radio'))->toBe(1);
	});
});

/*
 *	What every step carries over to the next one.
 *	Per step: [next step, keeps the pools, keeps the flags]
 */
function carried_steps() : array {
	$three = fn(bool $p2,bool $f2,bool $p3,bool $f3) => [2 => [3,$p2,$f2],3 => [4,$p3,$f3],4 => [1,true,true]];
	$two = fn(bool $p2,bool $f2) => [2 => [3,$p2,$f2],3 => [1,true,true]];
	$activities = [];
	foreach(['add.cache','add.data','add.log','add.spare','attach.data','attach.log','replace'] as $a) $activities[$a] = $three(false,false,true,false);
	foreach(['clear','trim','detach.data','detach.log','offline','remove.cache','remove.log','remove.spare'] as $a) $activities[$a] = $three(false,true,true,true);
	$activities['online'] = $three(false,false,true,true);
	foreach(['destroy','export'] as $a) $activities[$a] = $two(false,false);
	foreach(['reguid','history','upgrade','enable.encryption','scrub'] as $a) $activities[$a] = $two(false,true);
	foreach(['import','importlist','labelclear'] as $a) $activities[$a] = $two(true,false);
	$cases = [];
	foreach($activities as $act => $steps):
		foreach($steps as $step => $expected) $cases["$act step $step"] = [$act,$step,...$expected];
	endforeach;
	return $cases;
}

it('carries the selection to the next step',function(string $act,int $step,int $next,bool $with_pool,bool $with_flag) {
	$option = ($act === 'scrub') ? 'start' : 'keep';
	$r = zpool_request($act,$step,DEV + ['newdev' => ['ada2'],'newvdev' => ['vd_mirror'],'flag' => ['force'],'option' => $option]);
	expect($r->warnings)->toBe([])
		->and($r->times('render_submit'))->toBe(1)
		->and($r->nextStep())->toBe($next)
		->and($r->arg('render_submit','activity'))->toBe($act)
		->and($r->arg('render_submit','option'))->toBe(($act === 'scrub' && $step === 2) ? '' : $option)
		->and($r->arg('render_submit','a_pool'))->toBe($with_pool ? ['tank'] : [])
		->and($r->arg('render_submit','a_flag'))->toBe($with_flag ? ['force'] : []);
})->with(carried_steps());
