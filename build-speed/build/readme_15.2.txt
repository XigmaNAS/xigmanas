		README & CHANGELOG FOR XIGMANAS® 15.2.0.5 - Scytale-BETA

		IMPORTANT - PLEASE READ CAREFULLY

General note:
=============
Download your configuration file from the backup/restore page and store it in a safe location before upgrading your system.

Install from scratch instructions:
==================================
- Download the LiveUSB file, extract the image, and write the image to a USB media. Alternatevely, you can download the LiveCD ISO file and write it to a CD/DVD.
- Boot from the LiveCD/USB device and perform a XigmaNAS® installation onto a new boot media.

Warning:
========
Do not shortcut the installation procedure!
The LiveCD/USB image contains a file called embedded.img.xz. Do not extract this file and write the extracted image to a media.

Upgrade notes!
==============

Post-upgrade tasks:
===================
- You may need to clear your browser's cache to circumvent display issues.
- Make a backup of your configuration file and store it in a safe location.
- You may need to backup your databases and update your database tables to the latest version.

ZFS feature flags upgrade warning:
==================================
Enabling all supported feature flags on a pool can make the pool inaccessible on systems that do not support these feature flags.

Community extension "Extended GUI" warning:
===========================================
Warning! Extended GUI is not compatible with this release. Disable and remove the extension before upgrading.

Permanent restrictions:
=======================
- It is not possible to format a SoftRAID disk with MSDOS FAT16/32.
- It is not possible to encrypt a disk partition, the encryption of entire disks is supported.
- AFP shares with TimeMachine support are limited to a maximum of 4 shares.
- iperf3 is not backwards compatible with iperf2.x. Plese upgrade your client.

Minimum system requirements:
============================
Browser: Chrome, Firefox, Edge, Safari, Opera or any other recent browser.
Processor: Multicore 64-bit x86 processor or better.
Boot device: 4GB minimum for "Embedded" platform, 4GB for Full platform.
System memory: "Embedded" 2GB minimum RAM, "Full" platform 2GB minimum RAM.
An embedded installation on a USB/CF/SSD media is recommended.

 *Note: LiveCD is not supported on swap mode except installation and upgrading.
Swapless install (not recommended): physical memory 2GB RAM or higher required.
With swap*: physical memory 512MB RAM + swap 512MB minimum (swap 1024MB is recommended).

Restore configuration from backup instructions:
===============================================
1. Go to System > Backup/Restore > Restore and restore your configuration.
2. Go to Disks > Management > HDD Management
3. Select option "Clear configuration information before importing disks" and click "Import" button in the Import Disks section.
4. Re-activate S.M.A.R.T. monitoring and configure other settings on each disk.

 *Note: If you have RAID controllers but you cannot parse S.M.A.R.T. info properly, please add
  variables in System > Advanced > loader.conf to load the required kernel modules for controller
  support. Reboot and perform the above steps again.

Login error 403:
================
If you are presented with a login error 403 in the WebGUI, ensure your PC is on the same network.
By default, the Hosts Allow field under System > General is left empty. This setting allows anyone on the same network of the LAN interface to access the WebGUI.
With a space-delimited set of IP or CIDR notation, you can add computers from other networks.

HAST (Highly Available Storage):
================================
HAST configuration is still experimental in the WebGUI. You need CLI for some tasks.
To evaluate HAST, you need two of the same-configured XigmaNAS® servers.
iSCSI, CIFS, NFS, GPTUFS and ZFS on HAST is currently supported.
For master node of WebGUI, carp advskew is assumed as 0 or 1.

BUILD 15.2.0.5.xxxxx
====================
Changes:
- Upgrade underlying OS to 15.2-RELEASE Px.
- Upgrade jQuery to version 4.1.0.
- Upgrade dmidecode to version 3.7.
- Upgrade e2fsprogs to version 1.47.4.
- Upgrade open-vm-tools to version 13.0.10.
- Upgrade microcode amd to version 20251202.
- Upgrade netatalk to version 4.4.3.
- Upgrade pecl-APCu to version 5.1.28.
- Upgrade bash to version 5.3p20.
- Upgrade arconf to version 5.12.00.B28542.
- Upgrade python to version 3.12.
- Upgrade rsync to version 3.5.2.
- Upgrade samba to version 4.22.11.
- Upgrade lighttpd to version 1.4.85.
- Upgrade syncthing to version 2.1.7.
- Upgrade microcode intel to version 20261110.
- Upgrade cdialog to version 1.3-20260721.
- Upgrade zoneinfo to version 2026f.
- Upgrade php8 to version 8.4.29.
- Upgrade msmtp to version 1.8.34.
- Upgrade nano to version 9.4.
- Upgrade nut to version 2026.11.23.
- Upgrade transmission to version 4.1.5.
- Upgrade iperf3 to version 3.22.2.
- Upgrade gzip to version 1.15.
- Upgrade phpvirtualbox to version 7.2-4.
- Upgrade proftpd to version 1.3.9g.
- Upgrade virtualbox-ose to version 7.2.24.
- Upgrade tmux to version 3.8a.
- 

New:
- 

Fixed:
- 

Note for new user installs
==========================
XigmaNAS "embedded" install is recommended for practical all users.
Embedded is also intended to be resistant to (intentional or accidental) tampering.
The XigmaNAS "Full" install provide only some flexibility and ease for advanced OS customizations.
This is intended for some heavy advanced users that test/modify the OS.


Default login credentials:
==========================

 **** Default login credentials for the XigmaNAS® WebGUI ****
 username: admin
 password: xigmanas

 **** Default login credentials for the XigmaNAS® Console (CLI) ****
 username: root or [WebGUI username]
 password: xigmanas

 **** Default login credentials for phpVirtualBox ****
 username: admin
 password: admin

 **** Default login credentials for phpMyAdmin ****
 username: root
 password: leave blank, change password after first login!

It is recommended to change the default passwords as soon as possible.

Copyright:
==========
XigmaNAS® is copyright © 2018-2026 XigmaNAS® (info@xigmanas.com). All Rights Reserved.
XigmaNAS® is a registered trademark of Michael Zoon (zoon01@xigmanas.com). All Rights Reserved.

