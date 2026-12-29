<?php
/*
	diag_infos.inc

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

/**
 *	Add the tab navigation of the diagnostics information pages.
 *	@param object $document The page document.
 *	@param string $activePage File name of the page whose tab is highlighted.
 */
function diagInfosAddTabs($document,string $activePage): void {
	$tabs = [
		'diag_infos_disks.php' => gettext('Disks'),
		'diag_infos_disks_info.php' => gettext('Disks (Info)'),
		'diag_infos_part.php' => gettext('Partitions'),
		'diag_infos_smart.php' => gettext('S.M.A.R.T.'),
		'diag_infos_space.php' => gettext('Space Used'),
		'diag_infos_swap.php' => gettext('Swap'),
		'diag_infos_mount.php' => gettext('Mounts'),
		'diag_infos_raid.php' => gettext('Software RAID'),
		'diag_infos_iscsi.php' => gettext('iSCSI Initiator'),
		'diag_infos_ad.php' => gettext('MS Domain'),
		'diag_infos_samba.php' => gettext('SMB'),
		'diag_infos_testparm.php' => gettext('testparm'),
		'diag_infos_nfs.php' => gettext('NFS'),
		'diag_infos_ntpd.php' => gettext('NTP Server'),
		'diag_infos_ftpd.php' => gettext('FTP'),
		'diag_infos_wireguard.php' => gettext('WireGuard'),
		'diag_infos_rsync_client.php' => gettext('RSYNC Client'),
		'diag_infos_netstat.php' => gettext('Netstat'),
		'diag_infos_sockets.php' => gettext('Sockets'),
		'diag_infos_ipmi.php' => gettext('IPMI Stats'),
		'diag_infos_ups.php' => gettext('UPS'),
	];
	$tabnav = $document->
		add_area_tabnav()->
			add_tabnav_upper();
	foreach($tabs as $page => $label):
		$isActive = $page === $activePage;
		$tabnav->ins_tabnav_record($page,$label,$isActive ? gettext('Reload page') : '',$isActive);
	endforeach;
}
