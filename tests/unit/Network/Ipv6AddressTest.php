<?php

/*
 * FreeBSD expects "inet6" in front of the address in ifconfig_<if>_ipv6.
 * Without it every boot prints: $ifconfig_<if>_ipv6 needs leading "inet6" keyword.
 */

$rcconf = static fn (): string => file_get_contents(dirname(__DIR__, 3) . '/etc/rc.d/rcconf');

test('every IPv6 address written to rc.conf starts with inet6', function () use ($rcconf) {
	preg_match_all('/--value-of "([^"]*ipv6addr,[^"]*)"/', $rcconf(), $values);

//	one for LAN and one for the OPT interfaces
	expect($values[1])->toHaveCount(2)->each->toStartWith("concat('inet6 ',");
});

test('the automatic mode keeps the inet6 keyword', function () use ($rcconf) {
	expect(substr_count($rcconf(), '--output "inet6 accept_rtadv no_dad"'))->toBe(2);
});
