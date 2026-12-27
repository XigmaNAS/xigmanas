# Tests

Unit tests of the WebGUI, written with [Pest](https://pestphp.com) on top of PHPUnit, with fluent
expectations. Development only, they are not part of the image.

| Tool | Version |
|---|---|
| PHP | 8.4 |
| Pest | 5.5 |
| PHPUnit | 13.4 |

The exact versions are in `composer.lock`.

## Run

```sh
cd tests
composer install   # first time only
composer test
```

`XIGMANAS_SRC=/path/to/sources composer test` tests another source tree.

## How they work

The **real code** runs with everything around it replaced by stubs. No ZFS, root, browser or VM.

| Under test | Support | Tests |
|---|---|---|
| Disks > ZFS > Pools > Tools | `support/ZpoolToolsPage.php`: `zpool_request()` | `unit/ZpoolToolsTest.php` |
| Services > WireGuard | `support/WireguardPage.php`: `wireguard_request()` | `unit/WireguardPageTest.php` |
| `etc/inc/wireguard.inc` | | `unit/WireguardIncTest.php` |
| `etc/rc.d/wireguard` | `support/WireguardRc.php`: `wireguard_rc()` | `unit/WireguardRcTest.php` |
| lighttpd: OpenSSL end-of-life warning, `build/ports/lighttpd` | | `unit/LighttpdOpensslTest.php` |

`support/stubs.php` has the stubs shared by the pages.

## Add a test

Put it in the file of what it tests:

```php
it('stops a scrub on the selected pool', function () {
    $r = zpool_request('scrub', 3, ['pool' => ['tank'], 'option' => 'stop']);
    expect($r)->toRun("zpool scrub -s 'tank'");
});
```

Use `->with([...])` when only the data changes.

To test something new, add `support/<Name>.php` and `unit/<Name>Test.php`. Shared stubs go in
`support/stubs.php`, never twice.

## Before you change the code

1. Write the test against the current code and see it pass.
2. Break the code on purpose and see the test fail.
3. Change the code. The test passes, or you update it because the behaviour changed on purpose.
4. Try the page by hand: JavaScript, styles and a real system are not tested.
