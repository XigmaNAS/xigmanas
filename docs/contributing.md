# Help with the documentation

You do not need to install anything, only a GitHub account.

## Correct a page

1. Click the pencil at the top of the page. The text opens on GitHub.
2. Change it and click **Commit changes**.
3. GitHub offers to create a *pull request*. Accept it.

A maintainer reads the change and publishes it. The website is updated by itself.

## How to write

The pages are text files in [Markdown](https://commonmark.org/help/):

```markdown
## A title

Some text with **bold** and a [link](zfs.md).

1. First step
2. Second step
```

- Write short sentences. Many readers do not speak English as their first language.
- Write the path of a page like this: **Disks > ZFS > Datasets**.
- Never publish real passwords, keys or public addresses.

## See the result on your computer

This is optional.

```sh
python3 -m venv venv
venv/bin/pip install -r docs/requirements.txt
venv/bin/sphinx-build -W docs docs/_build/html
```

## Tests of the WebGUI

This part is for developers. The WebGUI has unit tests written with [Pest](https://pestphp.com) 5 on top
of PHPUnit, for PHP 8.4. They are in the `tests/` directory of the sources and are not part of the image.

```sh
cd tests
composer install   # first time only
composer test
```

The tests run the real PHP code with everything around it replaced by stubs, so no ZFS, root access,
browser or virtual machine is needed.

Before you change the code:

1. Write the test against the current code and see it pass.
2. Break the code on purpose and see the test fail.
3. Change the code. The test passes, or you update it because the behaviour changed on purpose.
4. Try the page by hand: JavaScript, styles and a real system are not tested.

How to add a test is described in `tests/README.md`, next to the tests.
