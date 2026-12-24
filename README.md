# cpKamra Restore

A WordPress plugin that restores a site from the backups its hosting provider makes with [cpKamra](https://gitlab.com/csbitbt/apps/cpkamra) on a cPanel server.

It makes no backups itself. **It needs a hosting provider with cpKamra 1.3 or later that has turned the plugin on.** Without that it only shows its status screen, which says what is missing and what to ask the provider for.

- Restore everything, only the database, only the files, or single files and folders.
- Download a file, a folder or the database from a backup.
- "Back up now", and a backup before WordPress updates itself, a plugin or a theme automatically.
- A status screen that checks every requirement one by one, a dashboard widget and a Site Health test.

The plugin contacts no server on the internet: it talks to cpKamra on the same server through a local socket. What it asks there is in [readme.txt](readme.txt), under "External services".

![The backups of the site](.github/screenshots/screenshot-1.png)

![One backup: restore everything, only the database or only the files](.github/screenshots/screenshot-2.png)

## Installation

It needs WordPress 5.3 and PHP 7.4 or later.

1. Get the plugin: your hosting provider may have installed it already or offer it. Otherwise take `cpkamra-wordpress-<version>.zip` of a release from `https://repo.csb-it.hu/releases/v<version>/`; the versions are the [tags](https://github.com/CSB-IT/cpkamra-restore/tags) of this repository.
2. In WordPress, open **Plugins → Add New → Upload Plugin**, choose the zip, and activate the plugin.
3. Open **cpKamra → Status**. If something is missing, send your hosting provider the text under "What to ask your hosting provider".

GitHub's own "Download ZIP" unpacks to a folder with another name than `cpkamra-restore`, so WordPress would take it for another plugin. Use the zip of the release.

Hosting providers find the setting in cpKamra's [installation guide](https://gitlab.com/csbitbt/apps/cpkamra/-/blob/main/docs/INSTALL.md).

## Where it is developed

The plugin is developed together with cpKamra, in [its repository](https://gitlab.com/csbitbt/apps/cpkamra), because its texts, its build and its tests depend on cpKamra's agent. That repository is the source of record. Each release is exported here as one commit and one tag. The PHP, the script and the translations are the files that run: nothing is minified or generated here.

Issues and pull requests are welcome here. An accepted pull request is not merged with GitHub's button: we carry the change over to cpKamra's repository, and it comes back here with the next release. [CONTRIBUTING.md](CONTRIBUTING.md) says how.

## Reporting a problem

- **A bug or a wish:** open an [issue](https://github.com/CSB-IT/cpkamra-restore/issues). Say which versions of the plugin, WordPress and PHP you use and what **cpKamra → Status** shows. Leave out passwords, and names or paths you do not want to be public.
- **A security problem:** please open no public issue. Use **Security → [Report a vulnerability](https://github.com/CSB-IT/cpkamra-restore/security/advisories/new)**, which only the maintainers can read.
- **A restore that did not do what you expected:** ask your hosting provider first. The backups and the server's log are there.

## License

Copyright (C) 2026 CSB IT Bt.

This program is free software; you can redistribute it and/or modify it under the terms of the GNU General Public License as published by the Free Software Foundation; either version 2 of the License, or (at your option) any later version (GPL-2.0-or-later). The text of version 2 is in [LICENSE](LICENSE).

cpKamra itself is a separate program under another license. cpKamra Restore is not affiliated with cPanel or WordPress.
