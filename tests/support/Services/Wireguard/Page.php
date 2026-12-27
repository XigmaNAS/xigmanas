<?php
/*
	Page.php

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
 *	Runs the pages of Services > WireGuard without a running system. etc/inc/wireguard.inc
 *	is the real one, wg(8) is replaced by a script and everything else by stubs.
 */
require_once __DIR__ . '/../../stubs.php';

const PAGE_MODE_VIEW = 0;
const PAGE_MODE_EDIT = 1;
const PAGE_MODE_POST = 2;
const UPDATENOTIFY_MODE_UNKNOWN = -1;
const UPDATENOTIFY_MODE_NEW = 0;
const UPDATENOTIFY_MODE_MODIFIED = 1;
const UPDATENOTIFY_MODE_DIRTY = 2;
const UPDATENOTIFY_MODE_DIRTY_CONFIG = 3;

//	keys with the right shape, they are not real keys
define('PRIVATE_KEY',str_repeat('A',43) . '=');
define('PUBLIC_KEY',str_repeat('B',43) . '=');
define('PSK',str_repeat('C',43) . '=');
define('PEER_KEY',str_repeat('D',43) . '=');
define('OTHER_KEY',str_repeat('E',43) . '=');

function do_input_validation($data,$fields,$names,&$errors) { called('validate',['fields' => $fields]); }
function do_input_validation_type($data,$fields,$names,$types,&$errors) {
	if(!called('validate_type',['fields' => $fields,'types' => $types])) $errors[] = 'invalid type';
}
function write_config() { called('write_config',[]); }
function config_lock() {}
function config_unlock() {}
function rc_update_service($name) { called('rc_update_service',['name' => $name]); return 0; }
function mwexec($command) { called('mwexec',['command' => $command]); return $GLOBALS['running'] ? 0 : 1; }
function calc_skipviewmode($mode) { $mode = ($mode === PAGE_MODE_EDIT) ? PAGE_MODE_EDIT : PAGE_MODE_VIEW; return [$mode,$mode === PAGE_MODE_VIEW]; }
function stub_header($line) { $GLOBALS['location'] = $line; }
function print_input_errors($errors) { called('input_errors',['errors' => $errors]); }
function print_warning_box($text) { called('warning_box',['text' => $text]); }
function print_info_box($text) { called('info_box',['text' => $text]); }
function print_config_change_box() { called('change_box',[]); }
function get_std_save_message($code) { return "saved $code"; }
function html_titleline_checkbox2($id,$title,$checked,$caption) { called('enable_box',['checked' => $checked]); }
function html_textinfo2($id,$title,$text) { called("info.$id",['text' => $text]); }
function html_inputbox2($ctrlname,$title,$value,$desc = '',$required = false,$size = 0,$readonly = false,$altpadding = false,$maxlength = 0,$placeholder = '') { called("input.$ctrlname",['value' => $value]); }
function html_checkbox2($ctrlname,$title,$checked = false,$caption = '',$desc = '',$required = false,$readonly = false,$onclick = '',$altpadding = false) { called("checkbox.$ctrlname",['checked' => $checked]); }

//	pending changes: identifier of the row => mode
function updatenotify_set($notifier,$mode,$data) { $GLOBALS['notify'][$data] = $mode; }
function updatenotify_get_mode($notifier,$data) { return $GLOBALS['notify'][$data] ?? UPDATENOTIFY_MODE_UNKNOWN; }
function updatenotify_clear($notifier,$data) { unset($GLOBALS['notify'][$data]); }
function updatenotify_exists($notifier) { return !empty($GLOBALS['notify']); }
function updatenotify_delete($notifier) { $GLOBALS['notify'] = []; }
function updatenotify_process($notifier,$processor) {
	$code = 0;
	foreach($GLOBALS['notify'] as $data => $mode) $code |= $processor($mode,$data);
	return $code;
}

abstract class co_sphere_stub {
	public $grid = [];
	public $row = [];
	public function __construct(private readonly string $basename,private readonly string $extension) {}
	public function get_basename() { return $this->basename; }
	public function get_scriptname() { return "{$this->basename}.{$this->extension}"; }
	public function get_location() { return "Location: {$this->get_scriptname()}"; }
	public function html_button($value,$text) { called('button',['value' => $value]); return ''; }
}
class co_sphere_settings extends co_sphere_stub {
	public $row_default = [];
	public function copyrowtogrid() { foreach($this->row as $k => $v) $this->grid[$k] = $v; }
}
class co_sphere_grid extends co_sphere_stub {
	public $row_id;
	public $cbm_row;
	public $cbm_grid = [];
	private $notifier = '';
	public function get_modify() { return $this; }
	public function set_basename($name) { return $this; }
	public function set_notifier($name) { $this->notifier = $name; return $this; }
	public function get_notifier() { return $this->notifier; }
	public function get_notifier_processor() { return "{$this->notifier}_process_updatenotification"; }
	public function set_row_identifier($name) { return $this; }
	public function get_row_identifier() { return 'uuid'; }
	public function set_enadis($on) { return $this; }
	public function set_lock($on) { return $this; }
	public function is_enadis_enabled() { return true; }
	public function is_lock_enabled() { return false; }
	public function toggle() { return false; }
	public function get_cbm_name() { return 'cbm'; }
	public function get_cbm_button_val_delete() { return 'delete'; }
	public function get_cbm_button_val_disable() { return 'disable'; }
	public function get_cbm_button_val_enable() { return 'enable'; }
	public function get_cbm_button_val_toggle() { return 'toggle'; }
	public function doj() { return ''; }
	public function html_checkbox_toggle_cbm() { return ''; }
	public function html_checkbox_cbm($disabled) { called('row.checkbox',['disabled' => $disabled]); return ''; }
	public function html_toolbox($notprotected,$notdirty) { return ''; }
	public function html_footer_add($columns) { return ''; }
	public function html_button_toggle_rows() { return ''; }
	public function html_button_enable_rows() { return ''; }
	public function html_button_disable_rows() { return ''; }
	public function html_button_delete_rows() { return ''; }
	public function __call($name,$args) {
		if(str_starts_with($name,'setmsg_')) return $this;
		throw new BadMethodCallException($name);
	}
}

/*
 *	What one request did.
 */
final class WireguardRequest {
	use RecordedCalls;
	public function __construct(
		public readonly array $calls,public readonly array $warnings,public readonly array $config,
		public readonly ?string $location,public readonly array $notify,public readonly string $html
	) {}
	public function errors() : array { return $this->column('input_errors')[0]['errors'] ?? []; }
	public function settings() : array { return $this->config['wireguard'] ?? []; }
	public function peers() : array { return array_values($this->config['wireguard']['peer'] ?? []); }
	public function buttons() : array { return array_column($this->column('button'),'value'); }
}

/*
 *	Writes the stubs once and loads the real wireguard.inc with a fake wg(8).
 */
function wireguard_stub_dir() : string {
	static $work = null;
	if($work !== null) return $work;
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,4);
	$work = sys_get_temp_dir() . '/wireguard-test-' . getmypid();
	mkdir($work,0700,true);
	register_shutdown_function(function() use ($work) { array_map('unlink',glob("$work/*")); rmdir($work); });
	file_put_contents("$work/wg",'#!/bin/sh
echo "$*" >> "' . $work . '/wg.args"
[ -n "$FAKE_WG_FAIL" ] && exit 1
case "$1" in
genkey) echo "' . PRIVATE_KEY . '" ;;
genpsk) echo "' . PSK . '" ;;
pubkey) cat >> "' . $work . '/wg.stdin"; echo "' . PUBLIC_KEY . '" ;;
show) case "$3" in
	latest-handshakes) printf "%s\\t1000\\n%s\\t0\\n" "' . PEER_KEY . '" "' . OTHER_KEY . '" ;;
	transfer) printf "%s\\t2048\\t5242880\\n%s\\t0\\t0\\n" "' . PEER_KEY . '" "' . OTHER_KEY . '" ;;
	endpoints) printf "%s\\t192.0.2.7:40000\\n%s\\t(none)\\n" "' . PEER_KEY . '" "' . OTHER_KEY . '" ;;
	esac ;;
esac
');
	chmod("$work/wg",0700);
	$inc = str_replace("const WIREGUARD_WG = '/usr/bin/wg';","const WIREGUARD_WG = '$work/wg';",file_get_contents("$root/etc/inc/wireguard.inc"),$count);
	if($count !== 1) throw new RuntimeException('WIREGUARD_WG not found');
	file_put_contents("$work/wireguard_real.inc",$inc);
	require_once "$work/wireguard_real.inc";
	foreach(['autoload.php','auth.inc','guiconfig.inc','co_sphere.php','wireguard.inc','fbegin.inc','fend.inc','formend.inc'] as $f):
		file_put_contents("$work/$f","<?php\n");
	endforeach;
	//	functions of a page are declared once, the rest runs on every request
	foreach(['settings' => 'services_wireguard','peers' => 'services_wireguard_peer','peer' => 'services_wireguard_peer_edit'] as $key => $page):
		$source = file_get_contents("$root/www/$page.php");
		preg_match_all('/^function \w+\(.*?^\}\n/ms',$source,$functions);
		file_put_contents("$work/$key.functions.php","<?php\nuse common\\arr;\n" . implode('',$functions[0]));
		require_once "$work/$key.functions.php";
		$source = str_replace($functions[0],'',$source);
		$source = preg_replace(['/\bexit;/','/\bheader\(/'],['return;','stub_header('],$source);
		file_put_contents("$work/$key.page.php",$source);
	endforeach;
	return $work;
}

//	what was passed to wg(8): its arguments and its standard input
function wireguard_wg_log(string $what) : string {
	$file = wireguard_stub_dir() . "/wg.$what";
	return is_file($file) ? file_get_contents($file) : '';
}

/*
 *	One request to 'settings', 'peers' or 'peer'.
 */
function wireguard_request(
	string $page,array $post = [],array $get = [],array $wireguard = [],array $notify = [],
	bool $running = true,bool $wg = true,array $failing = []
) : WireguardRequest {
	global $config,$calls,$location;
	$work = wireguard_stub_dir();
	@unlink("$work/wg.args");
	@unlink("$work/wg.stdin");
	putenv($wg ? 'FAKE_WG_FAIL' : 'FAKE_WG_FAIL=1');
	$calls = [];
	$location = null;
	$config = ['wireguard' => $wireguard];
	$GLOBALS['notify'] = $notify;
	$GLOBALS['running'] = $running;
	$GLOBALS['failing'] = $failing;
	$GLOBALS['overrides'] = [];
	$_POST = $post;
	$_GET = $get;
	$d_sysrebootreqd_path = "$work/reboot-required";
	$warnings = [];
	$include_path = set_include_path($work . PATH_SEPARATOR . get_include_path());
	set_error_handler(function($no,$msg,$file) use (&$warnings) {
		if(error_reporting() & $no) $warnings[] = $msg;
		return true;
	});
	ob_start();
	try {
		include "$work/$page.page.php";
	} finally {
		$html = ob_get_clean();
		restore_error_handler();
		set_include_path($include_path);
		putenv('FAKE_WG_FAIL');
	}
	return new WireguardRequest($calls,$warnings,$config,$location,$GLOBALS['notify'],$html);
}
