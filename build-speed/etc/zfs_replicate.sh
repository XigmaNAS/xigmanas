#!/bin/sh
#
#	zfs_replicate.sh
#
#	Part of XigmaNAS® (https://www.xigmanas.com).
#	Copyright © 2018-2026 XigmaNAS® <info@xigmanas.com>.
#	All rights reserved.
#
#	Usage: zfs_replicate.sh <uuid>
#	       zfs_replicate.sh --list
#	       zfs_replicate.sh --test <uuid>      check the connection and the destination
#	       zfs_replicate.sh --dry-run <uuid>   say what would be sent, send nothing
#
#	Replicates a dataset to another dataset of this NAS, or of another NAS over
#	SSH, as configured in Disks > ZFS > Scheduler > Replicate Snapshot.
#	The destination is never rolled back or overwritten.
#
#	Cron starts it with the uuid of a task, the WebGUI uses the same script for
#	Run now (no option), Test connection (--test) and the list of tasks.
#
#	What a run does, in this order:
#	  1. takes the lock of the task, a task which is still running is skipped
#	  2. reads the task from config.xml and checks the source and the destination
#	  3. finishes an interrupted transfer, if the destination has one
#	  4. looks for the newest snapshot of this task which both sides have, a recursive
#	     task then sends the descendants which do not have it on the destination yet
#	  5. takes a new snapshot and sends it, in full the first time and only the
#	     changes since the common snapshot afterwards, and checks that it arrived for
#	     every dataset
#	  6. removes the older snapshots of the task from the source
#	  7. applies the retention rules on the destination
#	The copy of <source> is <destination dataset>/<last name of source>, read only
#	and without mount point or shares of the source.
#
#	Snapshots are named repl-<first 8 characters of the uuid>-YYYYMMDD-HHMMSS
#	(UTC). Only snapshots with the prefix of the task are ever destroyed.
#
#	Settings of a task (//zfs/scheduler/snapshotreplicate/param):
#	  path             source dataset
#	  destination      destination dataset on this NAS
#	  remotehost       other NAS, empty for a local replication
#	  remoteuser, remoteport, remotedataset, hostkey
#	  recursive        include the descendent datasets
#	  exclude          descendants left out, relative to the source
#	  keepdestination  keep the newest N snapshots on the destination
#	  keepdaily, keepweekly, keepmonthly
#	                   keep the last snapshot of each of the newest days, weeks
#	                   and months. All four 0: nothing is removed
#	  bandwidthlimit   KiB per second, 0 for no limit, needs mbuffer
#	The SSH key pair is in //zfs/replication, shared by all tasks.
#
#	Files:
#	  /var/run/zfs_replicate_<uuid>.status  result of the last run, for the WebGUI
#	  /var/run/zfs_replicate_<uuid>.lock    one instance per task
#	  /var/log/zfs_replicate.log            messages of all runs, the newest 2000 lines,
#	                                        shown in Diagnostics > Log
#	Messages go to syslog with the tag zfsreplicate. A failed run also sends an
#	email if the system has a recipient configured.
#
#	Exit status: 0 done or all checks passed, 1 failed, 64 wrong usage,
#	75 the task is still running. A network failure is tried again up to 5 times.

# shellcheck disable=SC1091,SC3043,SC3040
# the rc scripts of the system are not checked, "local" and "set -o pipefail" work
# in the FreeBSD sh although POSIX does not have them
. /etc/rc.subr
. /etc/email.subr

load_rc_config msmtp

PATH=/sbin:/bin:/usr/sbin:/usr/bin:/usr/local/sbin:/usr/local/bin
export PATH

# mbuffer looks for its defaults file there. Without it, a run started by the WebGUI begins
# the message of a failure with a warning of mbuffer instead of the reason.
HOME="${HOME:-/root}"
export HOME

_tag="zfsreplicate"

_mode=""
case "$1" in
	--list|--test|--dry-run) _mode="$1"; shift ;;
esac

if [ "${_mode}" = "--list" ]; then
	/usr/local/bin/xml sel -t -m "//zfs/scheduler/snapshotreplicate/param" \
		-v uuid -o "	" -v path -o "	" -v remotehost -o "	" -v destination -o "	" -v remotedataset -n \
		"${configxml_file:-/conf/config.xml}"
	exit 0
fi

_uuid="$1"

case "${_uuid}" in
	""|*[!0-9a-fA-F-]*)
		echo "usage: ${0##*/} [--test|--dry-run] <uuid> | --list" >&2
		exit 64
		;;
esac

_status="/var/run/zfs_replicate_${_uuid}.status"

# the messages of all tasks are also written to one file, shown in Diagnostics > Log
_logfile="/var/log/zfs_replicate.log"
_logfile_lines=2000
_task="//zfs/scheduler/snapshotreplicate/param[uuid='${_uuid}']"
_label=$( configxml_get "${_task}/remotehost" )
if [ -n "${_label}" ]; then
	_label="${_label}:$( configxml_get "${_task}/remotedataset" )"
else
	_label=$( configxml_get "${_task}/destination" )
fi
_label="$( configxml_get "${_task}/path" ) -> ${_label}"

# say "message" [priority]: to syslog and to the log file, a check or a dry run stays out of it
say()
{
	logger ${2:+-p "$2"} -t "${_tag}" "$1"
	[ -n "${_mode}" ] ||
		printf '%s %s: %s\n' "$( date "+%Y-%m-%d %H:%M:%S" )" "${_label}" "$( printf '%s' "$1" | tr '\n' ' ' )" >> "${_logfile}"
}

# keep the newest lines of the log file
trim_log()
{
	[ -f "${_logfile}" ] && [ "$( wc -l < "${_logfile}" )" -gt "${_logfile_lines}" ] || return 0
	tail -n "${_logfile_lines}" "${_logfile}" > "${_logfile}.${_uuid}" && cat "${_logfile}.${_uuid}" > "${_logfile}"
	rm -f "${_logfile}.${_uuid}"
}

# remember how the last run ended, the WebGUI shows it. result is ok, failed or running
set_status()
{
	[ -z "${_mode}" ] || return 0
	printf 'time=%s\nresult=%s\nmessage=%s\n' "$( date +%s )" "$1" "$( printf '%s' "$2" | tr '\n' ' ' )" > "${_status}.new" &&
		mv "${_status}.new" "${_status}"
}

# run only one instance of a task at a time, a check or a dry run does not need it
if [ -z "${_mode}" ] && [ "${_ZFS_REPLICATE_LOCKED}" != "${_uuid}" ]; then
	_ZFS_REPLICATE_LOCKED="${_uuid}" /usr/bin/lockf -s -t 0 "/var/run/zfs_replicate_${_uuid}.lock" /bin/sh "$0" "${_uuid}"
	_result=$?
	if [ ${_result} -eq 75 ]; then
		say "task ${_uuid} is still running, skipped"
	fi
	exit ${_result}
fi

# report a failure: syslog, status file and email
notify()
{
	local _to

	say "$1" user.err
	echo "$1" >&2
	set_status failed "$1"
	_to=$( configxml_get "//system/email/sendto" )
	if [ -n "${_to}" ]; then
		send_email "${_to}" "ZFS replication failed on %h" "$1"
	fi
}

# fail "message" [retry]
# A failure that may go away by itself (network, destination busy) is marked "retry", the
# retry loop below runs the task again and only reports it when the last attempt fails.
fail()
{
	local _again

	_again="$2"
#	ssh refused the key or the host key, only the user can fix that
	case "$1" in
		*"Permission denied ("*|*"Host key verification failed"*) _again="" ;;
	esac
	if [ -n "${_mode}" ]; then
		echo "error: $1" >&2
		exit 1
	fi
	if [ "${_again}" = "retry" ] && [ -n "${_ZFS_REPLICATE_MSG}" ]; then
		say "$1" user.warning
		printf '%s' "$1" > "${_ZFS_REPLICATE_MSG}"
		exit 69
	fi
	notify "$1"
	exit 1
}

# try again a few times, waiting longer after each failure. A transfer interrupted on the
# way is resumed by the next attempt. The lock is kept meanwhile, so the next scheduled
# run is skipped instead of running twice. ZFS_REPLICATE_WAIT (seconds) is for testing.
if [ -z "${_mode}" ] && [ -z "${_ZFS_REPLICATE_MSG}" ]; then
	set_status running "started $( date )"
	trim_log
	say "run started"
	_msgfile=$( mktemp -t zfs_replicate_msg ) || exit 1
	trap 'rm -f "${_msgfile}"' EXIT
	_attempt=1
	_max=5
	_wait=${ZFS_REPLICATE_WAIT:-30}
	while :; do
		_ZFS_REPLICATE_MSG="${_msgfile}" /bin/sh "$0" "${_uuid}"
		_result=$?
		if [ ${_result} -eq 0 ]; then
			set_status ok "completed"
		fi
		[ ${_result} -eq 69 ] || exit ${_result}
		if [ ${_attempt} -ge ${_max} ]; then
			notify "$( cat "${_msgfile}" ) (gave up after ${_attempt} attempts)"
			exit 1
		fi
		say "attempt ${_attempt} of ${_max} failed, trying again in ${_wait} seconds"
		sleep "${_wait}"
		_wait=$(( _wait * 2 ))
		_attempt=$(( _attempt + 1 ))
	done
fi

# one attempt. Everything below runs again for each retry.
# temporary files hold the SSH key, only root may read them
umask 077
_tmp=$( mktemp -d -t zfs_replicate ) || fail "cannot create a temporary directory"
trap 'rm -rf "${_tmp}"' EXIT
_log="${_tmp}/log"

# settings of the task
_xpath="//zfs/scheduler/snapshotreplicate/param[uuid='${_uuid}']"
_source=$( configxml_get "${_xpath}/path" )
_host=$( configxml_get "${_xpath}/remotehost" )
if [ -n "${_host}" ]; then
	_parent=$( configxml_get "${_xpath}/remotedataset" )
else
	_parent=$( configxml_get "${_xpath}/destination" )
fi
if [ -z "${_source}" ] || [ -z "${_parent}" ]; then
	fail "task ${_uuid} has no source or destination"
fi
_target="${_parent}/${_source##*/}"
_where="${_target}"

# remote NAS: build the ssh command. The host key is the one stored with the task, an
# unknown or changed key is refused.
if [ -n "${_host}" ]; then
	_user=$( configxml_get "${_xpath}/remoteuser" )
	_port=$( configxml_get "${_xpath}/remoteport" )
	_port=${_port:-22}
	_hostkey=$( configxml_get "${_xpath}/hostkey" )
#	these values end up in a command line of the destination
	case "${_host}" in -*|*[!A-Za-z0-9._:-]*) fail "invalid remote host" ;; esac
	case "${_user}" in ""|-*|*[!a-z0-9_.-]*) fail "invalid remote user" ;; esac
	case "${_port}" in *[!0-9]*) fail "invalid remote port" ;; esac
	case "${_target}" in -*|*[!A-Za-z0-9_.:/-]*) fail "invalid remote dataset ${_target}" ;; esac
	[ -n "${_hostkey}" ] || fail "no host key stored for ${_host}"
	if [ "${_port}" -eq 22 ]; then
		echo "${_host} ${_hostkey}" > "${_tmp}/known_hosts"
	else
		echo "[${_host}]:${_port} ${_hostkey}" > "${_tmp}/known_hosts"
	fi
	configxml_get "//zfs/replication/privatekey" | /usr/bin/openssl base64 -d -A > "${_tmp}/key"
	[ -s "${_tmp}/key" ] || fail "there is no replication key, open the task in the WebGUI to create it"
	_ssh="/usr/bin/ssh -i ${_tmp}/key -p ${_port} -l ${_user} -o BatchMode=yes -o IdentitiesOnly=yes
		-o StrictHostKeyChecking=yes -o UserKnownHostsFile=${_tmp}/known_hosts -o GlobalKnownHostsFile=/dev/null
		-o ConnectTimeout=20 -o ServerAliveInterval=30 -o ServerAliveCountMax=4"
	_where="${_host}:${_target}"
fi

# run a command where the destination is, dst_in passes standard input to it
dst()
{
	if [ -n "${_host}" ]; then
		${_ssh} -n "${_host}" "$@"
	else
		"$@"
	fi
}
dst_in()
{
	if [ -n "${_host}" ]; then
		${_ssh} "${_host}" "$@"
	else
		"$@"
	fi
}

# both sides must be there before anything is created. ssh returns 255 when it cannot connect.
zfs list -H -o name "${_source}" >/dev/null 2>&1 || fail "source ${_source} is not available"
dst /sbin/zfs list -H -o name "${_parent}" >/dev/null 2>"${_log}"
case $? in
	0) ;;
	255) fail "cannot connect to ${_host}: $( cat "${_log}" )" retry ;;
	*) fail "destination ${_parent} is not available: $( cat "${_log}" )" ;;
esac

_recursive=""
_send=""
if configxml_isset "${_xpath}/recursive"; then
	_recursive="-r"
	_send="-R"
fi
# encrypted datasets are sent raw, the destination never sees the plain data
if zfs get -H -o value ${_recursive} -t filesystem,volume encryption "${_source}" | grep -v '^off$' >/dev/null; then
	_send="${_send} -w"
fi

# descendants left out of a recursive task, given relative to the source
_exclude=""
if [ -n "${_recursive}" ]; then
	for _name in $( configxml_get "${_xpath}/exclude" | tr ',' ' ' ); do
		case "${_name}" in
			/*|*/|-*|*[!A-Za-z0-9_.:/-]*) fail "invalid excluded dataset ${_name}" ;;
		esac
		zfs list -H -o name "${_source}/${_name}" >/dev/null 2>&1 || fail "excluded dataset ${_source}/${_name} does not exist"
		_exclude="${_exclude}${_exclude:+,}${_source}/${_name}"
	done
	[ -z "${_exclude}" ] || _send="${_send} -X ${_exclude}"
fi

_prefix="repl-$( echo "${_uuid}" | cut -c 1-8 )-"

# retention on the destination: the newest N snapshots of this task and the last one of each of
# the newest days, weeks and months. All of them 0 keeps everything.
number_value()
{
	local _value

	_value=$( configxml_get "${_xpath}/$1" )
	case "${_value}" in ""|*[!0-9]*) _value=0 ;; esac
	echo "${_value}"
}
_keep=$( number_value keepdestination )
_daily=$( number_value keepdaily )
_weekly=$( number_value keepweekly )
_monthly=$( number_value keepmonthly )
_retention=""
[ $(( _keep + _daily + _weekly + _monthly )) -gt 0 ] && _retention="yes"

# mbuffer evens out the stream and limits its speed, it is optional unless a limit is set
_mbuffer="/usr/local/bin/mbuffer"
_limit=$( number_value bandwidthlimit )
if [ "${_limit}" -gt 0 ] && [ ! -x "${_mbuffer}" ]; then
	fail "the speed limit of this task needs ${_mbuffer}, which is not installed"
fi

# the stream of zfs send passes through here
buffer()
{
	if [ ! -x "${_mbuffer}" ]; then
		cat
	elif [ "${_limit}" -gt 0 ]; then
		"${_mbuffer}" -q -s 128k -m 64M -R "${_limit}k"
	else
		"${_mbuffer}" -q -s 128k -m 64M
	fi
}

# names of the snapshots of this task, newest first
own_snapshots()
{
	zfs list -H -d 1 -t snapshot -o name -S createtxg "${_source}" | sed -n "s/^.*@\(${_prefix}.*\)\$/\1/p"
}

# Reads the snapshot names of this task, newest first, and prints those which no retention rule
# keeps. The newest one is never printed, neither is a name without the time stamp of this task.
# The time stamps are UTC, a week starts on Monday.
expired_snapshots()
{
	awk -v prefix="${_prefix}" -v last="${_keep}" -v daily="${_daily}" \
		-v weekly="${_weekly}" -v monthly="${_monthly}" '
	# days since 1970-01-01
	function days(y, m, d) {
		if (m <= 2) { y--; m += 12 }
		return 365 * y + int(y / 4) - int(y / 100) + int(y / 400) + int((153 * (m - 3) + 2) / 5) + d - 1 - 719468
	}
	{
		stamp = substr($0, length(prefix) + 1)
		if (index($0, prefix) != 1 || length(stamp) != 15 || stamp !~ /^[0-9]+-[0-9]+$/) next
		day = substr(stamp, 1, 8)
		month = substr(stamp, 1, 6)
		week = int((days(substr(stamp, 1, 4) + 0, substr(stamp, 5, 2) + 0, substr(stamp, 7, 2) + 0) + 3) / 7)
		n++
		keep = (n == 1 || n <= last + 0)
		if (!(day in seen_day)) { seen_day[day] = 1; if (++count_day <= daily + 0) keep = 1 }
		if (!(week in seen_week)) { seen_week[week] = 1; if (++count_week <= weekly + 0) keep = 1 }
		if (!(month in seen_month)) { seen_month[month] = 1; if (++count_month <= monthly + 0) keep = 1 }
		if (!keep) print
	}'
}

# names of the snapshots of this task on the destination, newest first
destination_snapshots()
{
	dst /sbin/zfs list -H -d 1 -t snapshot -o name -S createtxg "${_target}" 2>/dev/null </dev/null |
		sed -n "s/^.*@\(${_prefix}.*\)\$/\1/p"
}

# true if snapshot $1 exists on source and destination and is the same one
is_common()
{
	local _guid

	_guid=$( zfs get -H -p -o value guid "${_source}@$1" ) || return 1
	grep -qxF "$( printf '%s\t%s' "${_target}@$1" "${_guid}" )" "${_tmp}/destination"
}

# read the snapshots of the destination
list_destination()
{
	dst /sbin/zfs list -H -p -d 1 -t snapshot -o name,guid "${_target}" > "${_tmp}/destination" 2>"${_log}"
}

# Prints the datasets which have snapshot $1 on the source and not on the destination, relative to
# the source and parents first. Excluded datasets are left out.
missing_datasets()
{
	zfs list -H -p -r -t snapshot -o name,guid "${_source}" > "${_tmp}/all_source" 2>"${_log}" || return 1
	dst /sbin/zfs list -H -p -r -t snapshot -o name,guid "${_target}" > "${_tmp}/all_destination" 2>"${_log}" || return 1
	awk -F '\t' -v source="${_source}" -v target="${_target}" -v snapshot="$1" -v exclude="${_exclude}" '
	BEGIN { count = split(exclude, left_out, ",") }
	FILENAME == ARGV[1] { guid[substr($1, length(target) + 1)] = $2; next }
	{
		at = index($1, "@")
		if (substr($1, at + 1) != snapshot) next
		dataset = substr($1, 1, at - 1)
		for (i = 1; i <= count; i++) if (index(dataset "/", left_out[i] "/") == 1) next
		if (guid[substr($1, length(source) + 1)] != $2) print substr(dataset, length(source) + 1)
	}' "${_tmp}/all_destination" "${_tmp}/all_source" | LC_ALL=C sort
}

# Sends snapshot ${_base} of the dataset $1, relative to the source, since the newest snapshot
# which both sides have or in full. It can be resumed. The properties arrive with the next recursive stream.
complete_dataset()
{
	local _from _name _guid _raw _exists

#	the name ends up in a command line of the destination
	case "$1" in *[!A-Za-z0-9_.:/-]*) fail "${_where}$1 is missing on the destination and cannot be sent on its own because of its name" ;; esac
	_from=""
	dst /sbin/zfs list -H -o name "${_target}$1" >/dev/null 2>"${_log}"
	_exists=$?
	[ ${_exists} -ne 255 ] || fail "cannot connect to ${_host}: $( cat "${_log}" )" retry
	if [ ${_exists} -eq 0 ]; then
		for _name in $( zfs list -H -d 1 -t snapshot -o name -S createtxg "${_source}$1" | sed -n "s/^.*@\(${_prefix}.*\)\$/\1/p" ); do
			_guid=$( zfs get -H -p -o value guid "${_source}$1@${_name}" ) || continue
			if grep -qxF "$( printf '%s\t%s' "${_target}$1@${_name}" "${_guid}" )" "${_tmp}/all_destination"; then
				_from="-i @${_name}"
				break
			fi
		done
		[ -n "${_from}" ] || fail "${_where}$1 has diverged from ${_source}$1: it exists but has no snapshot in common with this task, nothing was changed. Rename or destroy it and run the task again"
	fi
	_raw=""
	case "${_send}" in *" -w"*) _raw="-w" ;; esac
	say "completing ${_source}$1@${_base} on ${_where}$1 ${_from}"
	set -o pipefail
#	shellcheck disable=SC2086
	if ! { zfs send ${_raw} ${_from} "${_source}$1@${_base}" | buffer | dst_in /sbin/zfs receive -s -u "${_target}$1"; } 2>"${_log}"; then
		fail "completing the replication of ${_source}$1 to ${_where}$1 failed: $( cat "${_log}" )" retry
	fi
}

# token of an interrupted transfer to the dataset $1 of the destination, relative to the target,
# "-" or empty if there is none
resume_token()
{
	dst /sbin/zfs get -H -o value receive_resume_token "${_target}$1" 2>/dev/null
}

# Continues the interrupted transfer $2 of the dataset $1, relative to the source. If its snapshot
# is gone only the partial data on the destination is discarded.
resume_transfer()
{
	local _info _usable _name

#	the token ends up in a command line of the destination and of this NAS
	case "$2" in *[!0-9a-zA-Z-]*) fail "invalid resume token on ${_where}$1" ;; esac
	case "$1" in *[!A-Za-z0-9_.:/-]*) fail "${_where}$1 has a partial receive which is not from this task, nothing was changed" ;; esac
	_info=$( zfs send -n -v -t "$2" 2>&1 )
	_usable=$?
	_name=$( echo "${_info}" | sed -n 's/^[[:space:]]*toname = //p' )
	case "${_name}" in
		"${_source}$1@${_prefix}"*) ;;
		*) fail "${_where}$1 has a partial receive which is not from this task, nothing was changed" ;;
	esac
	if [ ${_usable} -eq 0 ]; then
		say "resuming ${_name} to ${_where}$1"
		set -o pipefail
		if ! { zfs send -t "$2" | buffer | dst_in /sbin/zfs receive -s -u "${_target}$1"; } 2>"${_log}"; then
			fail "resuming the replication to ${_where}$1 failed: $( cat "${_log}" )" retry
		fi
	else
		say "discarding the partial receive of ${_name} on ${_where}$1"
		dst /sbin/zfs receive -A "${_target}$1" 2>"${_log}" || fail "cannot discard the partial receive on ${_where}$1: $( cat "${_log}" )"
	fi
}

# Prints the descendants of the destination which have an interrupted transfer and its token,
# relative to the target. Excluded datasets are left out.
interrupted_datasets()
{
	dst /sbin/zfs get -H -r -t filesystem,volume -o name,value receive_resume_token "${_target}" > "${_tmp}/tokens" 2>"${_log}" || return 1
	awk -F '\t' -v source="${_source}" -v target="${_target}" -v exclude="${_exclude}" '
	BEGIN { count = split(exclude, left_out, ",") }
	$2 != "-" && $2 != "" && $1 != target {
		dataset = substr($1, length(target) + 1)
		for (i = 1; i <= count; i++) if (index(source dataset "/", left_out[i] "/") == 1) next
		print dataset "\t" $2
	}' "${_tmp}/tokens"
}

# continue an interrupted transfer of this task before anything new is sent
_token=$( resume_token "" )
if [ -n "${_token}" ] && [ "${_token}" != "-" ]; then
	if [ -n "${_mode}" ]; then
		echo "ok: an interrupted transfer is waiting on ${_where}, the next run resumes it"
		exit 0
	fi
	resume_transfer "" "${_token}"
fi

# find the base of the incremental: the newest snapshot of this task present on both sides.
# An existing destination without one is left alone.
_base=""
dst /sbin/zfs list -H -o name "${_target}" >/dev/null 2>"${_log}"
_exists=$?
[ ${_exists} -ne 255 ] || fail "cannot connect to ${_host}: $( cat "${_log}" )" retry
if [ ${_exists} -eq 0 ]; then
	if [ -n "${_recursive}" ] && [ -z "${_mode}" ]; then
		interrupted_datasets > "${_tmp}/interrupted" || fail "cannot read ${_where}: $( cat "${_log}" )" retry
		while IFS='	' read -r _name _token; do
			resume_transfer "${_name}" "${_token}"
		done < "${_tmp}/interrupted"
	fi
	list_destination || fail "cannot list the snapshots of ${_where}: $( cat "${_log}" )" retry
	for _name in $( own_snapshots ); do
		if is_common "${_name}"; then
			_base="${_name}"
			break
		fi
	done
	if [ -z "${_base}" ]; then
		fail "${_where} has diverged from ${_source}: it exists but has no snapshot in common with this task, nothing was changed. Rename or destroy the destination dataset, or choose another one, and run the task again"
	fi
fi

# A recursive transfer which was interrupted, or a dataset which is no longer excluded, leaves
# descendants without the base on the destination. zfs send would take them as replicated and
# skip them without an error.
: > "${_tmp}/missing"
if [ -n "${_recursive}" ] && [ -n "${_base}" ]; then
	missing_datasets "${_base}" > "${_tmp}/missing" || fail "cannot compare ${_source} with ${_where}: $( cat "${_log}" )" retry
fi

# --test and --dry-run end here, nothing has been changed so far
if [ -n "${_mode}" ]; then
	echo "ok: source ${_source} is available"
	echo "ok: destination ${_parent} is reachable${_host:+ on ${_host}}"
	if [ ${_exists} -ne 0 ]; then
		echo "ok: ${_where} does not exist yet, the first run sends everything"
	else
		echo "ok: ${_where} exists and shares the snapshot ${_base} with the source"
	fi
	if [ -s "${_tmp}/missing" ]; then
		echo "ok: $( grep -c . "${_tmp}/missing" ) descendants are not complete on the destination, the next run completes them"
	fi
	if [ -n "${_exclude}" ]; then
		echo "ok: left out: ${_exclude}"
	fi
	if [ "${_limit}" -gt 0 ]; then
		echo "ok: the speed is limited to ${_limit} KiB/s"
	fi
	if [ "${_mode}" = "--dry-run" ]; then
		if [ -n "${_base}" ]; then
			_bytes=$( zfs get -H -p -o value "written@${_base}" "${_source}" )
			echo "dry run: would send the changes since ${_base}, ${_bytes} bytes written since then${_recursive:+ (top dataset only)}"
		else
			_bytes=$( zfs get -H -p -o value referenced "${_source}" )
			echo "dry run: would send ${_source} in full, ${_bytes} bytes${_recursive:+ (top dataset only)}"
		fi
		if [ -n "${_retention}" ]; then
			echo "dry run: retention on the destination: newest ${_keep}, daily ${_daily}, weekly ${_weekly}, monthly ${_monthly}"
			# the run would add one snapshot, apply the rules as if it were there
			{
				echo "${_prefix}$( date -u "+%Y%m%d-%H%M%S" )"
				[ ${_exists} -eq 0 ] && destination_snapshots
			} > "${_tmp}/retention"
			echo "dry run: would delete $( expired_snapshots < "${_tmp}/retention" | grep -c . ) of $( grep -c . "${_tmp}/retention" ) snapshots of this task on the destination after sending"
		fi
	fi
	exit 0
fi

# complete the base before the changes since then are sent
while IFS= read -r _name; do
	complete_dataset "${_name}"
done < "${_tmp}/missing"

# take the snapshot and send it
_snapshot="${_prefix}$( date -u "+%Y%m%d-%H%M%S" )"
zfs snapshot ${_recursive} "${_source}@${_snapshot}" || fail "cannot create snapshot ${_source}@${_snapshot}"

_incremental=""
if [ -n "${_base}" ]; then
	_incremental="-i @${_base}"
fi

say "sending ${_source}@${_snapshot} to ${_where} ${_incremental}"
# "receive -s" keeps the state of an interrupted transfer. In a recursive one that is the dataset
# which was on the way, the next attempt resumes it and then sends the ones still missing.
set -o pipefail
# the options of send are separate words on purpose
# shellcheck disable=SC2086
if ! { zfs send ${_send} ${_incremental} "${_source}@${_snapshot}" | buffer |
		dst_in /sbin/zfs receive -s -u -o readonly=on -x mountpoint -x sharenfs -x sharesmb "${_target}"; } 2>"${_log}"; then
	_error=$( cat "${_log}" )
#	drop the snapshot only if the destination can be asked, did not receive it and
#	has nothing to resume, otherwise it is still needed
	_token=$( resume_token "" )
	if { [ -z "${_token}" ] || [ "${_token}" = "-" ]; } &&
			dst /sbin/zfs list -H -o name "${_parent}" >/dev/null 2>&1 &&
			! dst /sbin/zfs list -H -o name "${_target}@${_snapshot}" >/dev/null 2>&1; then
		zfs destroy ${_recursive} "${_source}@${_snapshot}"
	fi
#	the destination changed since the last run, trying again cannot help
	case "${_error}" in
		*"has been modified"*|*"more recent snapshots"*|*"most recent snapshot"*|*"does not match incremental source"*)
			fail "${_where} has diverged from ${_source}: it was changed after the last replication, nothing was overwritten. Remove the newer snapshots or changes from the destination, or rename it, and run the task again: ${_error}" ;;
	esac
	fail "replication of ${_source} to ${_where} failed: ${_error}" retry
fi

# the replication is only done when the snapshot arrived for every dataset. The older snapshots
# are kept until then, the next attempt completes what is missing.
if [ -n "${_recursive}" ]; then
	missing_datasets "${_snapshot}" > "${_tmp}/missing" || fail "cannot compare ${_source} with ${_where}: $( cat "${_log}" )" retry
	if [ -s "${_tmp}/missing" ]; then
		fail "the replication of ${_source} to ${_where} is not complete, missing: $( sed "s|^|${_source}|" "${_tmp}/missing" | tr '\n' ' ' )" retry
	fi
fi

# remove older snapshots of this task from the source, the last one is the next base
for _name in $( own_snapshots ); do
	if [ "${_name}" != "${_snapshot}" ]; then
		zfs destroy ${_recursive} "${_source}@${_name}" || say "cannot destroy ${_source}@${_name}"
	fi
done

# apply the retention on the destination. The newest snapshot is the base of the next
# incremental and is always kept. Other snapshots (other tasks, manual ones) are never touched,
# and a snapshot that cannot be destroyed (hold, clone) is only logged: the data is already
# replicated.
if [ -n "${_retention}" ]; then
	destination_snapshots | expired_snapshots | while IFS= read -r _name; do
		case "${_name}" in
			""|"${_snapshot}"|*[!A-Za-z0-9_.:-]*) continue ;;
		esac
		dst /sbin/zfs destroy ${_recursive} "${_target}@${_name}" 2>"${_log}" </dev/null ||
			say "cannot destroy ${_where}@${_name}: $( cat "${_log}" )"
	done
fi
say "replication of ${_source} to ${_where} completed"
