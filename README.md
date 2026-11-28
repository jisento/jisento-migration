# Jisento Migration

Export, import and migrate a complete WordPress site using `.jisento` packages or a short-lived migration key.

## Features

- Export a full site (database, uploads, themes, plugins) into one `.jisento` package.
- Import a package on a new or existing WordPress site, with URL replacement that is safe for serialized data.
- Server-to-server migration with a short-lived migration key. No manual download or upload needed.
- Works in small steps, so it runs on shared hosting with strict time and memory limits.

## Requirements

- WordPress 6.0 or newer
- PHP 7.4 or newer

## Installation

1. Download the latest zip from the WordPress.org plugin page (or build one from this repository).
2. In WordPress go to Plugins > Add New > Upload Plugin and install the zip.
3. Open "Jisento Migration" in the admin menu.

## Development

The tests are plain PHP and Node scripts in the `tests/` folder:

    php tests/suffix-file-test.php
    node tests/admin-js-test.js

## License

GPL-2.0-or-later. See the LICENSE file.
