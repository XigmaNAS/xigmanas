<?php
/*
	ZpoolToolsPage.php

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
 *	Runs www/disks_zfs_zpool_tools.php without ZFS or a running system. Every
 *	dependency is a stub that records its calls.
 *	XIGMANAS_SRC selects another source tree than the one these tests are in.
 */
namespace common {
	class arr {
		static function &make_branch(array &$c,...$k) { foreach($k as $x) { if(!isset($c[$x])) $c[$x] = []; $c = &$c[$x]; } return $c; }
		static function sort_key(array &$a,$k) { uasort($a,fn($x,$y) => strcmp($x[$k],$y[$k])); return $a; }
		static function search_ex($n,$h,$k) { foreach($h as $i => $r) { if(($r[$k] ?? null) === $n) return $i; } return false; }
	}
}
namespace gui {
	class document { function __call($n,$a) { return $this; } }
}
namespace {
	function called(string $name,array $args) {
		$GLOBALS['calls'][] = [$name,$args];
		if($name === 'render_command_and_execute'):
			$GLOBALS['commands'][] = trim("zpool {$args['subcommand']} " . implode(' ',$args['a_param']));
			return $GLOBALS['exit_code'];
		endif;
		return !in_array($name,$GLOBALS['failing'],true);
	}
	function stub_is_dir($d) { return in_array($d,$GLOBALS['dirs'],true); }
	function gtext($s) { return $s; }
	function html_separator2() {}
	function html_titleline2($title = '') { called('title',['title' => $title]); return ''; }
	function html_text2($id,$tag,$text) { called('text',['id' => $id,'text' => $text]); }
	class co_zpool_info {
		public function configuration_loaded() { return true; }
		public function __call($n,$a) {
			if(str_starts_with($n,'set_')):
				called("zpool.$n",$a);
				return null;
			endif;
			if($n === 'get_all_pools') return ['tank' => [],'data' => []];
			if($n === 'get_all_spare_devices') return [['device.path' => 'ada9']];
			if(str_starts_with($n,'get_pools')) return [$n => []];
			return ['111' => ['device.path' => 'ada1p1','from' => $n],'222' => ['from' => $n]];
		}
	}
	class co_geom_info {
		public function get_available_provider() {
			return [['name' => 'ada3','mediasize' => 5],['name' => 'ada2','mediasize' => 5],['name' => 'gpt/swap','mediasize' => 5],['name' => 'cd0','mediasize' => 0]];
		}
		public function get_provider_by_name(&$a,$n) { called('geom.provider',['name' => $n]); }
	}

	/*
	 *	What one request did.
	 */
	final class ZpoolRequest {
		public function __construct(public readonly array $calls,public readonly array $commands,public readonly array $warnings) {}
		public function arg(string $name,string $arg) : mixed {
			foreach($this->calls as [$n,$a]):
				if($n === $name) return $a[$arg] ?? null;
			endforeach;
			return "<$name not called>";
		}
		public function times(string $name) : int { return count(array_filter($this->calls,fn($c) => $c[0] === $name)); }
		public function titles() : array { return array_column($this->column('title'),'title'); }
		public function results() : array { return array_column($this->column('render_command_result'),'result'); }
		public function nextStep() : mixed { return $this->arg('render_submit','pageindex'); }
		public function offeredPools() : array { return array_keys($this->arg('render_pool_edit','a_items')); }
		public function devicesFrom() : string { return $this->arg('render_pooldev_edit','a_items')['111']['from']; }
		private function column(string $name) : array { return array_column(array_values(array_filter($this->calls,fn($c) => $c[0] === $name)),1); }
	}

	/*
	 *	Writes the stubs once: drawing functions only record, the helpers of the
	 *	page are the real ones.
	 */
	function zpool_stub_dir() : string {
		static $work = null;
		if($work !== null) return $work;
		$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,2);
		$work = sys_get_temp_dir() . '/zpool-test-' . getmypid();
		mkdir($work,0700,true);
		register_shutdown_function(function() use ($work) { array_map('unlink',glob("$work/*")); rmdir($work); });
		$render = file_get_contents("$root/etc/inc/disks_zfs_zpool_tools_render.inc");
		//	helpers of the page are tested for real, everything that draws is a stub
		$real = ['render_zpool_begin','render_zpool_section','render_zpool_end','get_zpool_flag_params','get_zpool_pool_devices'];
		$stubs = "<?php\n";
		preg_match_all('/^function ((?:render|get_zpool)_\w+)\((.*)\)(?:\s*:\s*\w+)?\s*\{/m',$render,$m,PREG_SET_ORDER);
		foreach($m as [,$name,$args]):
			if(in_array($name,$real,true)):
				preg_match('/^function ' . $name . '\(.*?^\}\n/ms',$render,$body);
				$stubs .= $body[0];
			else:
				$stubs .= "function $name($args) { return called('$name',get_defined_vars()); }\n";
			endif;
		endforeach;
		$stubs .= <<<'PHP'
class co_zpool_flags {
	public function __construct(public $a_available_keys = [],public $a_selected_keys = []) {}
	public function render_available_keys() { called('flags.choose',['keys' => array_values($this->a_available_keys)]); }
	public function render_selected_keys() { called('flags.show',['keys' => array_values($this->a_available_keys)]); }
}
PHP;
		file_put_contents("$work/disks_zfs_zpool_tools_render.inc",$stubs);
		file_put_contents("$work/zpool_tools_page.php",str_replace('is_dir(','stub_is_dir(',file_get_contents("$root/www/disks_zfs_zpool_tools.php")));
		foreach(['autoload.php','auth.inc','zfs.inc','fbegin.inc','fend.inc','formend.inc','guiconfig.inc','co_zpool_info.inc','co_geom_info.inc'] as $f):
			file_put_contents("$work/$f","<?php\n");
		endforeach;
		return $work;
	}

	/*
	 *	One request to a step of an activity.
	 */
	function zpool_request(string $activity,int $step,array $post = [],int $exit = 0,array $failing = []) : ZpoolRequest {
		global $calls,$commands,$exit_code,$dirs,$config;
		$work = zpool_stub_dir();
		$calls = $commands = [];
		$exit_code = $exit;
		$GLOBALS['failing'] = $failing;
		$dirs = ['/dev/gpt','/dev/diskid','/dev'];
		$config = ['zfs' => ['pools' => ['pool' => []],'vdevices' => ['vdevice' => [
			['name' => 'vd_mirror','type' => 'mirror','device' => ['/dev/ada6','/dev/ada7']],
			['name' => 'vd_stripe','type' => 'stripe','device' => ['/dev/ada5']]
		]]]];
		$_POST = ['submit' => 'Next','pageindex' => (string)$step,'activity' => [$activity]];
		foreach($post as $k => $v):
			$_POST[$k] = ($k === 'option') ? [$v] : $v;
		endforeach;
		$warnings = [];
		$include_path = set_include_path($work . PATH_SEPARATOR . get_include_path());
		set_error_handler(function($no,$msg) use (&$warnings) { $warnings[] = $msg; return true; });
		ob_start();
		try {
			include "$work/zpool_tools_page.php";
		} finally {
			ob_end_clean();
			restore_error_handler();
			set_include_path($include_path);
		}
		return new ZpoolRequest($calls,$commands,$warnings);
	}
}
