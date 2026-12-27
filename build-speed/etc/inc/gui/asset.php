<?php
/*
	asset.php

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

namespace gui;

/**
 *	URLs of the CSS and JavaScript files of the WebGUI. The web server lets browsers
 *	keep them for an hour, so the URL carries a version of the content: a browser
 *	fetches a file again when it has changed and only then.
 */
class asset {
/**
 *	@global array $g
 *	@param string $url URL of a file below the document root, relative or absolute.
 *	@return string The URL with its version, unchanged if the file does not exist.
 */
	public static function url(string $url): string {
		global $g;

		$filename = sprintf('%s/%s',$g['www_path'],ltrim($url,'/'));
		if(!is_file($filename)):
			return $url;
		endif;
		$isStylesheetScript = str_ends_with($filename,'.css.php');
		$version = $isStylesheetScript ? self::stylesheetVersion(basename($filename,'.css.php')) : base_convert((string)filemtime($filename),10,36);
		return sprintf('%s?v=%s',$url,$version);
	}
/**
 *	Version of what css::render() sends: the shipped file, the custom file of the
 *	user and how both are combined.
 *	@global array $config
 *	@global array $g
 *	@param string $name Name of the stylesheet, for example gui.
 */
	private static function stylesheetVersion(string $name): string {
		global $config,$g;

		$mode = $config['system']['webgui']["css{$name}filemode"] ?? '';
		$custom = $config['system']['webgui']["css{$name}file"] ?? '';
		$parts = [is_scalar($mode) ? (string)$mode : ''];
		foreach([sprintf('%s/css/%s.css',$g['www_path'],$name),is_scalar($custom) ? (string)$custom : ''] as $filename):
			$parts[] = $filename;
			$parts[] = is_file($filename) ? (string)filemtime($filename) : '';
		endforeach;
		return hash('crc32b',implode('|',$parts));
	}
}
