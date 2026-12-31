# XigmaNAS®

[![Nightly 15.2](https://img.shields.io/github/v/release/XigmaNAS/xigmanas?include_prereleases&filter=Nightly_Builds-15.2%2A&label=nightly)](https://github.com/XigmaNAS/xigmanas/releases)
[![Nightly 14.5](https://img.shields.io/github/v/release/XigmaNAS/xigmanas?include_prereleases&filter=Nightly_Builds-14.5%2A&label=nightly)](https://github.com/XigmaNAS/xigmanas/releases)
[![Boot test](https://github.com/XigmaNAS/boot-tests/actions/workflows/boot-test.yml/badge.svg)](https://github.com/XigmaNAS/boot-tests/actions/workflows/boot-test.yml)
[![SourceForge downloads](https://img.shields.io/sourceforge/dt/xigmanas?label=SourceForge%20downloads)](https://sourceforge.net/projects/xigmanas/files/)

## Contents

- **[Downloads](#downloads)**
- **[Bugs and support](#bugs-and-support)**
- **[License](#license)**
- **[Development Manual: compile XigmaNAS®](#development-manual-compile-xigmanas)**
  - [1. Install FreeBSD XX.X RELEASE](#1-install-freebsd-xxx-release)
  - [2. Update FreeBSD](#2-update-freebsd)
  - [3. Install the required ports](#3-install-the-required-ports)
  - [4. Compile and build XigmaNAS from scratch](#4-compile-and-build-xigmanas-from-scratch)
  - [5. Making an updated translation template for Launchpad](#5-making-an-updated-translation-template-for-launchpad)
- **[Build loader.efi manual](#build-loaderefi-manual)**
  - [1. Install FreeBSD 15.2 RELEASE](#1-install-freebsd-152-release)
  - [2. Update FreeBSD](#2-update-freebsd-1)
  - [3. Create the working directory and CD to it](#3-create-the-working-directory-and-cd-to-it)
  - [4. Now is time to compile and build the custom loader.efi](#4-now-is-time-to-compile-and-build-the-custom-loaderefi)
  - [5. Create an UEFI bootable image for the XigmaNAS ISO, from now on we will use makefs to create an in-place image](#5-create-an-uefi-bootable-image-for-the-xigmanas-iso-from-now-on-we-will-use-makefs-to-create-an-in-place-image)
- **[Notes for rc.d scripts](#notes-for-rcd-scripts)**
  - [How to convert PHP code into rc-init scripts](#how-to-convert-php-code-into-rc-init-scripts)
- **[Release names](#release-names)**
- **[Source code, branches and workflow](#source-code-branches-and-workflow)**
  - [Branches and workflow](#branches-and-workflow)
  - [When to build](#when-to-build)
  - [Commit messages and release notes](#commit-messages-and-release-notes)
- **[Tests](#tests)**
  - [Run](#run)
  - [How they work](#how-they-work)
  - [Add a test](#add-a-test)
  - [Before you change the code](#before-you-change-the-code)

---

## Downloads

- **Official releases:** [SourceForge](https://sourceforge.net/projects/xigmanas/files/).
- **Nightly builds:** [SourceForge](https://sourceforge.net/projects/xigmanas/files/XigmaNAS-Nightly_Builds/) or
  [GitHub](https://github.com/rucko24/xigmanas-source-mirror/releases).

> **Nightly builds are for testing only.** They are not official releases: do not use them on a NAS with
> important data, and back up your configuration first.

## Bugs and support

**Do not open issues or pull requests on GitHub**, this repository is only a mirror and they are not followed. Use:

- [XigmaNAS forum](https://www.xigmanas.com/forums/)
- SourceForge: [bugs](https://sourceforge.net/p/xigmanas/bugs/),
  [feature requests](https://sourceforge.net/p/xigmanas/feature-requests/),
  [patches](https://sourceforge.net/p/xigmanas/patches/)

## License

XigmaNAS® is distributed under the BSD 2-clause license, see the header of the source files. Third-party
software included in the images has its own licenses, see [www/license.php](www/license.php).

---

## Development Manual: compile XigmaNAS®

This is the easiest way for studying/modifying XigmaNAS. It also assumes that the user has a bit of
understanding of FreeBSD, including modifying/adding new ports, packages and using the vi text editor.

### Prepare the XigmaNAS® development environment

### 1. Install FreeBSD XX.X RELEASE

On a dedicated PC, within VirtualBox on a XigmaNAS system, or on a PC with VMware Workstation Pro/QEMU
installed. Always match the same FreeBSD version as set in `XIGMANAS_GIT_BRANCH="releng/XX.X"` in the
file `functions.inc`.

The build environment needs less than 100 GB total hard drive space if only set up in a dedicated disk
slice for only building XigmaNAS. More space, like 150 GB, is recommended for active development. You
really don't want to run out of space when building.

When installing FreeBSD create two partitions, a swap (3.5 GB is a good swap size) and a `/` partition.
Avoid using the A (auto) command to partition the slice. You may get some warnings later about mail
security. Since this is a dedicated XigmaNAS build environment only, you can ignore this.

A working networking service with internet access is required to download the source files and ports.

> **Hint:** if you use the same machine for both a build environment and acting as your XigmaNAS server,
> use a different IP address for the build environment from the NAS environment (if you're not using
> DHCP). This can be done with a bridged adapter in the VM settings. This way, if you later SSH into
> either environment, you won't get warnings about a fingerprint change all the time.

Reboot to complete the system install. You now can log in as root.

### 2. Update FreeBSD

Now update your installed copy of FreeBSD with the latest patches and delete uncontrolled source files
(for a proper kernel build). Remember this is a FreeBSD build-only environment!

#### 2.1. Delete old source files

Delete the contents of the `/usr/src` directory.

```sh
rm -rf /usr/src
mkdir /usr/src
```

#### 2.2. Security update

Begin with installing the latest security patches:

```sh
freebsd-update fetch install
```

#### 2.3. Port update

Install the latest ports source. The first time use this command:

```sh
portsnap fetch extract
```

When done you can go on to step 2.4. Only for subsequent port updates use:

```sh
portsnap fetch update
```

#### 2.4. Reboot the system and log in as root

Root login is not necessary but really recommended. It's only the development environment.

### 3. Install the required ports

Go into the system ports and `make install clean`.

```sh
cd /usr/ports/shells/bash
make install clean
cd /usr/ports/sysutils/cdrtools
make install clean
cd /usr/ports/ports-mgmt/portupgrade
make install clean
cd /usr/ports/devel/git
make install clean
cd /usr/ports/devel/subversion
make install clean
```

#### 3.1. Download the XigmaNAS source code from SVN

Now we are ready to create the XigmaNAS directory and grab the source files.

#### 3.2. Create the XigmaNAS directory

This is the place where all source files will be stored and its scripts can be used.

```sh
mkdir /usr/local/xigmanas
```

#### 3.3. Fetch the latest XigmaNAS source files

Enter the following to get the sources in their right location:

```sh
cd /usr/local/xigmanas
svn co https://svn.code.sf.net/p/xigmanas/code/trunk svn
```

Only registered XigmaNAS developers can upload code to SVN.

### 4. Compile and build XigmaNAS from scratch

Now log in as root and start the compile/build script.

```sh
cd /usr/local/xigmanas/svn/build
./make.sh
```

> **Note:** the `./` in front of `make.sh` forces the shell to use the file in the current directory, and
> not search the path for the command.

The following BUILD ENVIRONMENT menu should come up, and the selections are self-explanatory:

![Build environment menu](doc/images/build-environment-menu.png)

Now press `2` to select "Enter Compile Menu". The following BUILD menu should come up:

![Compile menu](doc/images/compile-menu.png)

Select each menu item in order. When it gives you a choice of multiple choices, do one at a time. This
way many errors can be corrected or prevented before proceeding.

When you have compiled the ports with option 6-1 "Build ports", you need to compile a second time with
6-3 "Re-build ports" with only the ports "CA_ROOT_NSS", ICU and python2 selected. Now you're finally
ready to install the compiled ports with 6-4 "Install ports".

Notes:

- READ the README files in the various `svn/build` directories.
- Kernel patches should be applied only once. Trying multiple times will fail (see README).
- Building ports can be the most troubling, as source locations and revision numbers change. Once you get
  all the ports compiled, you may want to save those locally. Those files are fetched into
  `/usr/ports/distfiles`. Just remember to keep those up to date.
- 3 - Build/Install the Kernel: the second screen has all options set by default. Do not change them if
  you don't know what you are doing, it can cause errors on building or installing the kernel!

When done press `*` to exit, which takes you back to the main menu to select the option(s) for the final
product:

| Option | Creates | Notes |
|---|---|---|
| 10 | `Embedded.img.xz` file (firmware update) | The embedded upgrade file |
| 11 | `LiveUSB.img.gz` MBR file (rawrite to USB key) | LiveUSB file and embedded file |
| 12 | `LiveUSB.img.gz` GPT file (rawrite to USB key) | LiveUSB, embedded upgrade file and checksum files |
| 13 | LiveCD (ISO) file | LiveCD, embedded upgrade file and checksum files |
| 15 | Full (TGZ) update file | Full upgrade file for full install servers |

### 5. Making an updated translation template for Launchpad

For XigmaNAS® developers only!

XigmaNAS makes use of translation files to display the WebGUI in other languages than English. Only the
made `xigmanas.pot` has to be uploaded to SVN and Launchpad, as we only download the translations online
from Launchpad.

- 17 - Create the translations `xigmanas.pot` file from the source files.

> **Hint:** you are now able to locally update a translation `.po` with a program like Poedit. Google for it.

Good luck!

---

## Build loader.efi manual

This is the way for building the loader.efi with increased EFI_STAGING_SIZE, it also assumes that the user has a bit of understanding of FreeBSD, including adding ports, packages and using any text editor.

Let’s start prepare the FreeBSD development environment.

### 1. Install FreeBSD 15.2 RELEASE

On your dedicated PC (or under a Virtualbox (on XigmaNAS system), VMware/Qemu) install and setup FreeBSD, it need less than 15GB total hard drive space for only building the loader.efi, also setup the networking services as they are required to download the required source files and packages, then reboot to complete system install.

You now can login as root.

### 2. Update FreeBSD

Now, update your installed copy of FreeBSD with the latest patches.

#### 2.1. Security update

Begin with installing the latest security patches:

```sh
freebsd-update fetch install
```

#### 2.2. Now reboot the system and login as root

Root login is not necessary but really recommended. It’s only the development environment.

#### 2.3. Install the required ports

Go into the system ports and make install clean.

```sh
cd /usr/ports/security/ca_root_nss && make install clean
cd /usr/ports/devel/git && make install clean
```

### 3. Create the working directory and CD to it

This is the place where all source files will be stored.

```sh
mkdir /xigmanas
cd /xigmanas
```

#### 3.1. Download the required FreeBSD sources

```sh
git clone -b releng/15.2 https://git.FreeBSD.org/src.git
```

#### 3.2. CD to the release sources directory

```sh
cd src
```

#### 3.3. Prepare the build environment

```sh
make kernel-toolchain TARGET=amd64
make _includes TARGET=amd64
make buildenv TARGET=amd64 EFI_STAGING_SIZE=256
```

### 4. Now is time to compile and build the custom loader.efi

You can ignore some compile errors at this first “stand” stage only*.

```sh
make -C stand all
```

#### 4.1. Run make again on "stand/efi" to just compile the efi files we want, until the previous errors are sorted out*

```sh
make -C stand/efi all
```

#### 4.2. Copy the loader.efi files to the working directory

```sh
cp /usr/obj/xigmanas/src/amd64.amd64/stand/efi/loader_4th/loader_4th.efi /xigmanas
cp /usr/obj/xigmanas/src/amd64.amd64/stand/efi/loader_lua/loader_lua.efi /xigmanas
cp /usr/obj/xigmanas/src/amd64.amd64/stand/efi/loader_simp/loader_simp.efi /xigmanas
cp /usr/obj/xigmanas/src/amd64.amd64/stand/efi/loader_lua/loader_lua.efi /xigmanas/loader.efi
```

### 5. Create an UEFI bootable image for the XigmaNAS ISO, from now on we will use `makefs` to create an in-place image

Copy and paste the below commands one by one, it should work.

```sh
cd /xigmanas
mkdir -p efiroot/EFI/BOOT
cp loader.efi efiroot/EFI/BOOT/BOOTX64.efi
makefs -t msdos -s 8m -o fat_type=16,sectors_per_cluster=1,media_descriptor=248 efiboot.img efiroot
```

Note: "15.2" release was used in this guide to download and to work with, make sure the platform and version match the system as well as for XigmaNAS target working platform.

The FreeBSD version to use can be found in make.sh XIGMANAS_GIT_BRANCH.

---

## Notes for rc.d scripts

> **Warning:** take care about the script execution order when changing or adding new scripts.
> Don't forget to set the file property `svn:executable *`.

### How to convert PHP code into rc-init scripts

XMLStarlet is mostly used to create configuration files from services used
in XigmaNAS®. Most of the config files are created in the rc-init scripts
themselves. Several services need to have a PHP wrapper script because the
conversion from PHP code to a shell script is not done completely.

Most of the already completed shell scripts have the following structure:

```sh
#!/bin/sh
...
# XQUERY: -i "count(//servicename/enable) > 0" -o "0" -b
# RCVAR: rcvarname
...
. /etc/configxml.subr
...
# Custom commands
start_precmd="create_conf"

create_conf()
{
	# Config script is created here.
}
```

The XQUERY attribute is used by the /etc/rc.d/rcconf.sh script to find out
whether the service should be enabled or not. It is the path to the element in
/conf/config.xml that is used for evaluation.
The RCVAR attribute defines the name of the service. This can differ from the
filename. It is possible to set more than one service name.

**Example:**

```sh
# XQUERY: -i "count(//nfs/enable) > 0" -o "0" -b
# RCVAR: rpc_statd rpc_lockd
```

For the example above the following rc.conf entries are generated ('YES' or
'NO' depending on whether //nfs/enable is set):

```sh
rpc_statd_enable="YES|NO"
rpc_lockd_enable="YES|NO"
```

These two attributes are used mostly from services that are configurable using
the WebGUI and that are stored in the /conf/config.xml file.
The /etc/rc.d/rcconf.sh script evaluates these settings and creates the /etc/rc.conf file based on the configuration.

To create the services configuration file XMLStarlet is used to parse the config.xml
file. The following examples show how to convert PHP code to shell script.

**Example:**

```sh
if (isset($config['afp']['enable'])) {
		$mdnsresponderconf .= <<<EOD
EOD;
}

xml set -t -v "count(//afp/enable)" /conf/config.xml

if (is_array($config['mounts']['mount']))
{
	...
}

xml set -t ... "count(//mounts/mount) > 0" ... -b /conf/config.xml
```

Using the 'count()' XPATH function it is possible to emulate the PHP 'isset'
and 'is_array' function.

**Example:**

```sh
if ($config['samba']['sndbuf']) {
		$sambaconf .= <<<EOD
SO_SNDBUF={$config['samba']['sndbuf']}
EOD;
}

xml set -t \
	-i "string-length(//samba/sndbuf) > 0" -o "SO_SNDBUF=" -v "//samba/sndbuf" -b \
	/conf/config.xml

xml set -t \
	-i "string-length(//samba/sndbuf) > 0" -v "concat('SO_SNDBUF=',//samba/sndbuf)" -b \
	/conf/config.xml

xml set -t -m "//samba" \
	-i "string-length(sndbuf) > 0" -v "concat('SO_SNDBUF=',sndbuf)" -b \
	/conf/config.xml
```

The three examples above do all exactly the same but each of them does it more
elegantly than the previous one.
A simple PHP string check can be emulated by using the 'if' command XMLStarlet
provides (-i attribute). To do that the XPATH 'string-length' is used to check
if the string '//samba/sndbuf' is greater than 0. An 'if' condition has to be
closed by the -b attribute.
The -o attribute is used to simply give out a string. The -v attribute is used
to get the value from a specified XPATH element. It is possible to use
XPATH functions. In the third example the 'concat' function is used to format the
output.

**Example:**

```sh
if (is_array($config['mounts']['mount'])) {
		foreach ($config['mounts']['mount'] as $mountent) {
			$sambaconf .= <<<EOD
comment = {$mountent['desc']}
path = /mnt/{$mountent['sharename']}
writeable = yes
EOD;
}
}

xml set -t -m "//mounts/mount" \
	-v "concat('comment = ',desc)" -n \
	-v "concat('path = /mnt/',sharename)" -n \
	-o "writeable = yes" -n \
	/conf/config.xml
```

A 'foreach' loop can be implemented using the -m (match) attribute XMLStarlet
provides. The 'is_array' check is not needed in this case. The 'foreach' loop
is done for each element that matches //mounts/mount.

---

## Release names

All XigmaNAS® release names are taken from the novel *Dune* by Frank Herbert.

| Name | Release |
|---|---|
| Sandstorm | 9.0.0.1 |
| Shigawire | 9.2.0.1 |
| Nayla | 9.3.0.1 |
| Prescience | 10.1.0.2 |
| Prester | 10.2.0.2 |
| Pilingitam | 10.3.0.3 |
| Sayyadina | 11.0.0.3 |
| Atomics | 11.1.0.4 |
| Omnius | 11.2.0.4 |
| Parmentier | 11.3.0.4 |
| Accadia | 11.4.0.4 |
| Reticulus | 12.0.0.4 |
| Ingva | 12.1.0.4 |
| Ornithopter | 12.2.0.4 |
| Artisia | 12.3.0.4 |
| Glowpanel | 13.1.0.5 |
| Heighliner | 13.2.0.5 |
| Hesterion | 13.3.0.5 |
| Jalanto | 14.3.0.5 |
| Ingsley | 14.5.0.5 |

Also see [Original Dune](https://dune.wikia.com/wiki/Category:Original_Dune) and [Expanded Dune](https://dune.wikia.com/wiki/Category:Expanded_Dune).

---

## Source code, branches and workflow

The source code lives in the [SourceForge SVN repository](https://sourceforge.net/p/xigmanas/code/).
The GitHub repository is a read-only mirror: do not commit or merge there. The only
exception is the `docs` branch (documentation), which lives only on GitHub.

### Branches and workflow

```mermaid
flowchart LR
  L[local working copy<br/>write and try] --> D[branches/develop<br/>tested work]
  L -. long or risky work .-> E[experimental/name<br/>work branch]
  E -. when it works .-> D
  D -. write its documentation .-> G[docs/drafts/<br/>not published]
  D -. ports, kernel or build .-> B[test build]
  D --> Q{unit tests pass and<br/>tried following the draft?}
  B -.-> Q
  G -.-> Q
  Q -- no: fix --> L
  Q -- yes: svn merge --> T[trunk<br/>stable]
  T -. merged automatically .-> D
  T -->|move the draft| P[docs/<br/>published]
  P -. deployed automatically .-> W[xigmanas.readthedocs.io]
  T -->|merge what the release needs| M[branches/14.5.0.5<br/>maintenance]
  T --> N[nightly build<br/>when decided]
  M --> N
```

1. Work in your local working copy of `branches/develop`. Run `composer test` and try the change before you
   commit. Long or risky work goes to its own branch in `experimental/`.
2. Once a new feature can be used, write its documentation in `docs/drafts/`, in the `docs` branch.
   What is there is not published.
3. Try the change by hand following that text: if they do not match, the code or the text is wrong.
   A change of ports, the kernel or the build scripts needs a test build first, the unit tests do not
   compile anything.
4. When the change is tested and stable, and the tests pass, merge it into `trunk` with `svn merge`. Its
   documentation must be written by then.
5. After the merge, move the page to `docs/` and say from which revision the feature is available:
   Read the Docs deploys it by itself. A change of a page which is already published is edited after the
   merge too. Corrections of the text can be published at any time.
6. The changes of `trunk` are merged into `develop` automatically, run `svn update` before you work.
7. Changes for the maintenance branch `branches/14.5.0.5` go to `trunk` first, then are merged into it
   with `svn merge`, from the root of the branch.

### When to build

| Build | When | What for |
|---|---|---|
| Test build, from `develop` | Only for changes of ports, the kernel or the build scripts. The changed port alone is often enough | Try them before the merge |
| Nightly, from `trunk` and `branches/14.5.0.5` | After the merge, when decided. It does not start by itself | Give it to the users |

A change of the WebGUI can be tried by copying its files to a test machine, without a build. A change of
a port which is used by both versions is tried on both.

### Commit messages and release notes

The release notes of a build are made from these lines in the commit messages:

```
Ping: validate the target

Free text for the history. It is not part of the release notes.

Changelog-Fixed: Ping validates the target while typing.
```

| Line | Section of the release notes |
|---|---|
| `Changelog-New:` | New |
| `Changelog-Changes:` | Changes |
| `Changelog-Fixed:` | Fixed |
| `Changelog: none` | None, nothing for the user |

- Which line to use:
  - `Changelog-Changes:` only for upgrades of the OS and of programs, such as
    `Upgrade samba to version X.`
  - `Changelog-New:` for new features, new programs and changes of how something works.
  - `Changelog-Fixed:` for corrections, also the removal of something which should not be there.
- A commit can have several of these lines.
- A long text goes on in the next line, indented.
- Write them in English, for the user and not about the code.
- A newer `Changelog-Changes: Upgrade samba to version X.` replaces the older line of that program.
- The notes are read from the history of `trunk` (or of the maintenance branch): when you merge `develop`,
  write the lines **in the message of the merge commit**, those of `develop` are not inherited.

A new feature (`Changelog-New:`) also names its documentation page with `Docs:`, the file name without
`.md`, in `docs/` or `docs/drafts/` of the `docs` branch:

```
Changelog-New: Add an example feature.
Docs: example-name
```

Write `Docs: none` if the feature does not need a page. Repeat the line in the message of the merge commit.

**What happens if something is missing** (a warning does not stop the build):

| The commit has | Result |
|---|---|
| `Changelog-New:` and `Docs: <page>`, the page exists | Fine |
| `Changelog-New:` without `Docs:` | Warning |
| `Changelog-New:` and `Docs: <page>`, there is no such page | Warning |
| `Changelog-New:` and `Docs: none` | Fine, no page needed |
| `Changelog-Changes:` or `Changelog-Fixed:` | No page asked. Update an existing page by hand if it is now wrong |
| `Changelog: none` | Nothing in the release notes, no page asked |
| No `Changelog` line at all | It is not in the release notes, and it is listed as forgotten |

Failing unit tests **do** stop the build.

The check only looks for the file: it does not know whether the page is complete or up to date.

---

## Tests


Unit tests of the WebGUI, written with [Pest](https://pestphp.com) on top of PHPUnit, with fluent
expectations. Development only, they are not part of the image.

| Tool | Version |
|---|---|
| PHP | 8.4 |
| Pest | 5.5 |
| PHPUnit | 13.4 |

The exact versions are in `composer.lock`.

PHP needs the `gettext` extension, also on FreeBSD (`php84-gettext`).

### Run

```sh
cd tests
composer install   # first time only
composer test
```

`XIGMANAS_SRC=/path/to/sources composer test` tests another source tree.

On FreeBSD the tests can also run in a jail which has everything, nothing else has to be installed. As root,
in `tests/`: `sh jail.sh create` (once, about 600 MB), `sh jail.sh test` and `sh jail.sh delete`.

### How they work

The **real code** runs with everything around it replaced by stubs. No ZFS, root, browser or VM.

The folders of `unit/` and `support/` follow the menu of the WebGUI, for example `unit/Disks/Zfs/` or
`unit/Services/Samba/`. Tests of the image build are in `unit/Build/`. `support/` has the code which
runs what is tested, `support/stubs.php` the stubs shared by all.

To run only one part:

```sh
composer test -- unit/Services/Samba
```

### Add a test

Put it in the file of what it tests:

```php
it('stops a scrub on the selected pool', function () {
    $r = zpool_request('scrub', 3, ['pool' => ['tank'], 'option' => 'stop']);
    expect($r)->toRun("zpool scrub -s 'tank'");
});
```

Use `->with([...])` when only the data changes.

To test something new, add its folder in `unit/` and, if it needs support code, the same folder in
`support/`. Shared stubs go in `support/stubs.php`, never twice.

### Before you change the code

1. Write the test against the current code and see it pass.
2. Break the code on purpose and see the test fail.
3. Change the code and run the test again. If it fails, check whether you meant to change that
   behaviour: if yes, update the test, if not, fix the code.
4. Try the page by hand: JavaScript, styles and a real system are not tested.
