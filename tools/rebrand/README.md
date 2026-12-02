# Classic Cache

A fast static page cache for ClassicPress.

Classic Cache is a fork of [WP Super Cache](https://github.com/Automattic/wp-super-cache) by Automattic and Donncha Ó Caoimh, made for ClassicPress.
It removes the Jetpack and Jetpack Boost integration and promotions, and fixes ClassicPress compatibility.
Internal names, settings and cache files are the same as in WP Super Cache.

Version: {{VERSION}}

## Install

1. Download the zip from the [releases](https://github.com/Mycobee/classic-cache/releases).
2. In ClassicPress, go to Plugins > Add New > Upload Plugin, and upload the zip.
3. Activate the plugin, then go to Settings > Classic Cache.

Deactivate and delete WP Super Cache first, if the site uses it.

The [readme](readme.txt) has the settings, troubleshooting and FAQ.

## Development

Run the upstream PHPUnit suites against ClassicPress in Docker:

```sh
tools/test-classicpress.sh
```

## How the fork works

The `classicpress` branch is an upstream WP Super Cache release tag plus a short stack of commits:

1. Remove the Jetpack and Jetpack Boost code.
2. ClassicPress compatibility fixes and tests.
3. One generated commit from `tools/rebrand.php`, which changes the names that people see.

For a new upstream release, rebase the first two on the new tag, run `php tools/rebrand.php` again, run the tests, and commit.

## License

GPLv2 or later, the same as WP Super Cache.
See [LICENSE.txt](LICENSE.txt).
