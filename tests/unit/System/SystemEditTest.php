<?php
/*
	SystemEditTest.php

	Part of XigmaNAS® (https://www.xigmanas.com).
	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
	All rights reserved.
*/

/*
 *	The page prints $language in the class of the editor, also when no file has been loaded.
 *	Only a loaded file sets it, so it needs a value before. PHP does not show the warning.
 *	XIGMANAS_SRC selects another source tree than the one these tests are in.
 */
it('gives the language of the editor a value before a file is loaded',function() {
	$root = getenv('XIGMANAS_SRC') ?: dirname(__DIR__,3);
	$code = file_get_contents("$root/www/system_edit.php");
	$first = strpos($code,"\n\$language = '';");
	expect($first)->not->toBeFalse()
		->and($first)->toBeLessThan(strpos($code,'foreach($extension_to_language'));
});
