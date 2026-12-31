<?php

/*
 * The files which the ports of build/ports copy into the image, read from their Makefiles.
 */

function xigmanas_source(): string
{
    return getenv('XIGMANAS_SRC') ?: dirname(__DIR__, 3);
}

/** @return string[] paths relative to the root of the image, sorted; wildcards and unknown variables stay */
function port_installed_files(): array
{
    $found = [];
    foreach (glob(xigmanas_source() . '/build/ports/*/Makefile') as $makefile) {
        $port = basename(dirname($makefile));
        $text = preg_replace('/\\\\\n\s*/', ' ', file_get_contents($makefile));
        $text = strtr($text, [
            '${XIGMANAS_ROOTFS}' => 'ROOTFS', '${PREFIX}' => '/usr/local', '${LOCALBASE}' => '/usr/local',
            '${DATADIR}' => "/usr/local/share/$port",
        ]);
        preg_match_all('/^\t[\t @-]*(?:\$\{(?:INSTALL_[A-Z]+|CP|LN|MV)\}|cp|ln|mv|install)[ \t]+(.*ROOTFS.*)$/m', $text, $lines);
        preg_match_all('/\$\{MKDIR\}[^\n]*?ROOTFS(\S+)/', $text, $made);
        $folders = array_map(fn ($dir) => trim($dir, '/"\''), $made[1]);
        foreach ($lines[1] as $arguments) {
            $arguments = preg_split('/\s+/', trim(preg_replace('/\s*(\|\||&&|;|>).*$/', '', $arguments)));
            $arguments = array_values(array_filter($arguments, fn ($a) => !str_starts_with($a, '-')));
            $target = trim((string) array_pop($arguments), '"\'');
            if (!str_starts_with($target, 'ROOTFS')) {
                continue;
            }
            $path = trim(preg_replace('~/+~', '/', substr($target, 6)), '/');
            $isFolder = str_ends_with($target, '/') || in_array($path, $folders, true)
                || preg_match('~(^|/)(s?bin|lib|libexec|etc|rc\.d|modules|include|www)$~', $path);
            if (!$isFolder) {
                $found[$path] = true;
                continue;
            }
            foreach ($arguments as $source) {
                $found[ltrim("$path/" . basename(trim($source, '"\'')), '/')] = true;
            }
        }
    }
    $found = array_keys($found);
    sort($found, SORT_STRING);

    return $found;
}
