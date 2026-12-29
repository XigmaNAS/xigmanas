<?php
/*
	HeaderMenuTest.php

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.
*/

/*
 *	The header menu is kept in the session. get_headermenu of www/guiconfig.inc runs here in
 *	another PHP process, with a fake product revision and a session which already has a menu.
 *	XIGMANAS_SRC selects another source tree than the one these tests are in.
 */
function headermenu_of(array $session): array {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3);
	preg_match('/^function get_headermenu\(\): array \{.*?^\}/ms',file_get_contents("$root/www/guiconfig.inc"),$function);
	$code = implode("\n",[
		'class session { static function is_admin() { return true; } }',
		'function get_product_revision() { return "200"; }',
		'function get_product_buildtimestamp() { return "2000"; }',
		'if(!function_exists("gettext")) { function gettext($s) { return $s; } }',
		'$g = ["arch" => "x64","platform" => "x64-full"]; $config = [];',
		$function[0] ?? 'exit(1);',
		'$_SESSION = ' . var_export($session,true) . ';',
		'$menu = get_headermenu();',
		'echo json_encode(["menu" => array_keys($menu),"build" => $_SESSION["g"]["headermenu_build"] ?? null]);'
	]);
	$process = proc_open([PHP_BINARY,'-d','display_errors=stderr','-r',$code],[1 => ['pipe','w'],2 => ['pipe','w']],$pipes);
	$out = stream_get_contents($pipes[1]);
	stream_get_contents($pipes[2]);
	proc_close($process);
	return json_decode($out,true) ?? [];
}

it('builds the menu again after an upgrade',function(array $session) {
	$result = headermenu_of($session);
	expect($result['menu'])->toContain('services')->not->toContain('old')
		->and($result['build'])->toBe('200 2000');
})->with([
	'a menu of another build' => [['g' => ['headermenu' => ['old' => []],'headermenu_build' => '100 1000']]],
	'a menu kept before the build was recorded' => [['g' => ['headermenu' => ['old' => []]]]],
	'no menu yet' => [[]],
]);

it('keeps the menu of the same build',function() {
	$result = headermenu_of(['g' => ['headermenu' => ['old' => []],'headermenu_build' => '200 2000']]);
	expect($result['menu'])->toBe(['old']);
});
