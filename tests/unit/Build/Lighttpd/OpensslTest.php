<?php

/*
 * The lighttpd port and OpenSSL: which versions make mod_openssl warn that the
 * library is end-of-life, and which OpenSSL the port is built against.
 */

function lighttpd_port_file(string $name): string
{
    $src = getenv('XIGMANAS_SRC') ?: dirname(__DIR__, 4);

    return file_get_contents("$src/build/ports/lighttpd/$name");
}

/** True when the patched code compiles the end-of-life warning in for this version. */
function lighttpd_warns(int $version): bool
{
    // the lines of the patched file: context and additions of the patch
    $lines = preg_grep('/^[ +](?![+]{2})/', explode("\n", lighttpd_port_file('files/patch-src_mod__openssl.c')));
    $code = implode("\n", array_map(fn ($line) => substr($line, 1), $lines));
    preg_match('/#if (OPENSSL_VERSION_NUMBER(?:.*\\\\\n)*.*)/', $code, $m);

    $condition = str_replace("\\\n", ' ', $m[1] ?? '');
    $condition = preg_replace('/!\s*defined\(\w+\)/', 'true', $condition);
    $condition = str_replace('OPENSSL_VERSION_NUMBER', (string) $version, $condition);
    $condition = preg_replace('/\b(0x[0-9a-fA-F]+|\d+)L\b/', '$1', $condition);

    // nothing but numbers and operators may reach eval()
    expect($condition)->toMatch('/^(true|0x[0-9a-fA-F]+|\d+|[\s()&|<>=!])+$/');

    return eval("return (bool) ($condition);");
}

it('does not warn about a supported OpenSSL', function (int $version) {
    expect(lighttpd_warns($version))->toBeFalse();
})->with([
    '3.5.0' => 0x30500000,
    '3.5.9, base of FreeBSD 15.2' => 0x30500090,
    '4.0.0' => 0x40000000,
]);

it('warns about an end-of-life OpenSSL', function (int $version) {
    expect(lighttpd_warns($version))->toBeTrue();
})->with([
    '3.0.22, base of FreeBSD 14.5' => 0x30000160,
    '3.4.0' => 0x30400000,
    '3.6.0' => 0x30600000,
]);

it('is built against OpenSSL 3.5 on FreeBSD 14, installed apart from base', function () {
    preg_match('/^\.if \$\{OSVERSION\} < 1500000\n.*?^\.endif$/ms', lighttpd_port_file('Makefile'), $m);

    expect($m[0] ?? '')
        ->toContain('OPENSSL35=	${LOCALBASE}/openssl35')
        ->toContain('--with-openssl-includes=${OPENSSL35}/include')
        ->toContain('--with-openssl-libs=${OPENSSL35}/lib')
        ->toContain('${PORTSDIR}/security/openssl')
        ->toContain('PREFIX=${OPENSSL35}');
});

it('installs OpenSSL again when the version of the port changes', function () {
    expect(lighttpd_port_file('Makefile'))
        ->toContain('-V PKGVERSION')
        ->toContain('!= "$$want" ]')
        ->toContain('clean deinstall install clean')
        ->toContain('> ${OPENSSL35}/.port-version');
});

it('keeps the patch only for the version it was written for', function () {
    // lighttpd fixes this after 1.4.85 (issue 3327): drop the patch and this test with the update
    expect(lighttpd_port_file('Makefile'))->toMatch('/^PORTVERSION=\s+1\.4\.85$/m');
});
