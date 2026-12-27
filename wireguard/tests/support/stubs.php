<?php
/*
	stubs.php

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
 *	Stubs shared by the simulated pages. Every drawing function only records its call.
 */
namespace common {
	class arr {
		static function &make_branch(array &$c,...$k) { foreach($k as $x) { if(!isset($c[$x])) $c[$x] = []; $c = &$c[$x]; } return $c; }
		static function sort_key(array &$a,$k) { uasort($a,fn($x,$y) => strcmp($x[$k],$y[$k])); return $a; }
		static function search_ex($n,$h,$k) { foreach($h as $i => $r) { if(($r[$k] ?? null) === $n) return $i; } return false; }
	}
	class uuid {
		static function create_v4() { return '00000000-0000-4000-8000-000000000000'; }
	}
}
namespace gui {
	class document { function __call($n,$a) { return $this; } }
}
namespace {
	/*
	 *	Records a call. A test can make it return false or give it its own answer.
	 */
	function called(string $name,array $args) {
		$GLOBALS['calls'][] = [$name,$args];
		if(isset($GLOBALS['overrides'][$name])) return $GLOBALS['overrides'][$name]($args);
		return !in_array($name,$GLOBALS['failing'] ?? [],true);
	}
	function gtext($s) { return $s; }
	function html_separator2() {}
	function html_titleline2($title = '') { called('title',['title' => $title]); return ''; }
	function html_text2($id,$tag,$text) { called('text',['id' => $id,'text' => $text]); }

	trait RecordedCalls {
		public function arg(string $name,string $arg) : mixed {
			foreach($this->calls as [$n,$a]):
				if($n === $name) return $a[$arg] ?? null;
			endforeach;
			return "<$name not called>";
		}
		public function times(string $name) : int { return count(array_filter($this->calls,fn($c) => $c[0] === $name)); }
		private function column(string $name) : array { return array_column(array_values(array_filter($this->calls,fn($c) => $c[0] === $name)),1); }
	}
}
