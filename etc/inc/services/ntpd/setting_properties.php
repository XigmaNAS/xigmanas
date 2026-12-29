<?php
/*
	setting_properties.php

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

namespace services\ntpd;

use common\properties as myp;

class setting_properties extends grid_properties {
	public function init_allow(): myp\property_text {
		$description = gettext('IP addresses or networks in CIDR notation which may ask this server for the time, separated by a space. Leave empty to answer every client.');
		$placeholder = gettext('192.168.1.0/24 fd00::/64');
		$property = parent::init_allow();
		$property->
			set_id('allow')->
			set_description($description)->
			set_placeholder($placeholder)->
			set_defaultvalue('')->
			set_size(60)->
			set_maxlength(1024)->
			set_filter(FILTER_CALLBACK)->
			set_filter_flags(FILTER_REQUIRE_SCALAR)->
			set_filter_options([self::class,'filter_networks'])->
			set_message_error(sprintf('%s: %s',$property->get_title(),gettext('Enter IP addresses or networks in CIDR notation, separated by a space.')));
		return $property;
	}
	public function init_auxparam(): myp\property_auxparam {
		$description = gettext('These parameters are appended to /var/etc/ntp.conf.');
		$property = parent::init_auxparam();
		$property->set_description($description);
		return $property;
	}
	public function init_enable(): myp\property_enable {
		$property = parent::init_enable();
		$property->set_defaultvalue(false);
		return $property;
	}
	public function init_localclock(): myp\property_bool {
		$caption = gettext('Serve the system clock when no time server can be reached.');
		$description = gettext('Useful for networks without Internet access. The clients get the time of this host, right or wrong.');
		$property = parent::init_localclock();
		$property->
			set_id('localclock')->
			set_caption($caption)->
			set_description($description)->
			set_defaultvalue(false)->
			filter_use_default();
		return $property;
	}
/**
 *	Checks a list of IP addresses and networks.
 *	@param string $value
 *	@return string|null The list with single spaces, null if an entry is invalid
 */
	public static function filter_networks(string $value): ?string {
		$networks = preg_split('/\s+/',$value,-1,PREG_SPLIT_NO_EMPTY);
		foreach($networks as $network):
			[$address,$prefix] = array_pad(explode('/',$network,2),2,null);
			if(filter_var($address,FILTER_VALIDATE_IP) === false):
				return null;
			endif;
			$max = str_contains($address,':') ? 128 : 32;
			if(!is_null($prefix) && filter_var($prefix,FILTER_VALIDATE_REGEXP,['options' => ['regexp' => '/^\d{1,3}$/']]) === false):
				return null;
			endif;
			if((int)$prefix > $max):
				return null;
			endif;
		endforeach;
		return implode(' ',$networks);
	}
}
