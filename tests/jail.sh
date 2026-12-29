#!/bin/sh
# Runs the unit tests in a FreeBSD jail which this script creates. Needs FreeBSD and root.
#   sh jail.sh create    base system of the release of this machine, PHP, Composer and the extensions
#   sh jail.sh test      composer install (with network), then the tests (without network, as nobody)
#   sh jail.sh delete    removes the jail
# JAIL=<directory> changes where it is, /usr/local/xigmanas-tests if not given.
set -eu
JAIL=${JAIL:-/usr/local/xigmanas-tests}
SRC=$(cd "$(dirname "$0")/.." && pwd)
MARK=$JAIL/.xigmanas-test-jail
PHP=php84
PACKAGES="$PHP $PHP-composer"
for e in ctype curl dom filter gettext iconv intl mbstring pcntl phar posix session simplexml sockets tokenizer xml xmlwriter zlib; do
	PACKAGES="$PACKAGES $PHP-$e"
done

stop() { echo "jail.sh: $*" >&2; exit 2; }
[ "$(uname -s)" = FreeBSD ] || stop "this needs FreeBSD"
[ "$(id -u)" = 0 ] || stop "run it as root"
case $JAIL in /*/*) ;; *) stop "JAIL has to be an absolute directory, not $JAIL" ;; esac

# run a command in the jail: <inherit|disable> <user> <command>
injail() {
	net=$1 user=$2; shift 2
	jail -c path="$JAIL" mount.devfs ip4="$net" ip6="$net" exec.jail_user="$user" \
		command=/usr/bin/env HOME=/work/home COMPOSER_ALLOW_SUPERUSER=1 /bin/sh -c "$*" < /dev/null
}

create() {
	[ ! -e "$JAIL" ] || stop "$JAIL exists already, delete it first"
	release=$(freebsd-version -u | sed 's/-p[0-9]*$//')
	case $release in *-RELEASE) ;; *) stop "only for a -RELEASE, this is $release" ;; esac
	url=https://download.freebsd.org/releases/$(uname -m)/$release/base.txz
	mkdir -p "$JAIL"
	: > "$MARK"
	echo "Fetching $url"
	fetch -o "$JAIL/base.txz" "$url"
	tar -xpf "$JAIL/base.txz" -C "$JAIL"
	rm "$JAIL/base.txz"
	cp /etc/resolv.conf "$JAIL/etc/"
	ASSUME_ALWAYS_YES=yes pkg -c "$JAIL" install -y $PACKAGES
	echo "Jail ready: $JAIL"
}

run_tests() {
	[ -e "$MARK" ] || stop "there is no jail, run: sh jail.sh create"
	trap 'umount "$JAIL/dev" 2> /dev/null || true' EXIT
	rm -rf "$JAIL/work"
	mkdir -p "$JAIL/work/home" "$JAIL/work/src"
	# a copy: the tests cannot change the sources
	tar -C "$SRC" --exclude .svn --exclude .git --exclude vendor -cf - . | tar -C "$JAIL/work/src" -xf -
	chown -R nobody:nobody "$JAIL/work"
	injail inherit root "cd /work/src/tests && composer install --no-interaction --no-progress"
	chown -R nobody:nobody "$JAIL/work"
	injail disable nobody "cd /work/src/tests && vendor/bin/pest --test-directory=unit"
}

delete() {
	[ -e "$JAIL" ] || stop "there is no jail at $JAIL"
	# only a directory which "create" has made is removed
	[ -e "$MARK" ] || stop "$JAIL was not made by this script, not removed"
	umount "$JAIL/dev" 2> /dev/null || true
	if mount | grep -q " on $JAIL/"; then stop "something is still mounted below $JAIL"; fi
	chflags -R noschg "$JAIL"
	rm -rf "$JAIL"
	echo "Removed $JAIL"
}

case ${1:-} in
	create) create ;;
	test) run_tests ;;
	delete) delete ;;
	*) sed -n '2,7s/^# \{0,1\}//p' "$0"; exit 2 ;;
esac
