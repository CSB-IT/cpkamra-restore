# Contributing

Issues and pull requests are welcome.

## Issues

Say which versions of the plugin, WordPress and PHP you use, what you did, and what **cpKamra → Status** shows. Leave out passwords, and names or paths you do not want to be public. A security problem does not belong in an issue: use **Security → [Report a vulnerability](https://github.com/CSB-IT/cpkamra-restore/security/advisories/new)**.

## Pull requests

This repository holds one snapshot per release. The plugin is developed in [cpKamra's repository](https://gitlab.com/csbitbt/apps/cpkamra), together with the agent it talks to and the tests. So a pull request goes this way:

1. You open it against `main`, and we review it here.
2. We carry an accepted change over to cpKamra's repository, where the tests run, and name you in the changelog. If you do not want to be named, say so.
3. We close the pull request with a note. The change appears here with the next release, not as a merge.

For a larger change, open an issue first, so that nobody works in vain.

What helps:

- The plugin runs on WordPress 5.3 and PHP 7.4 and later.
- Every text can be translated (text domain `cpkamra-restore`). The translations in `languages/` are English's Hungarian, German and Slovenian; corrections to them are welcome too.
- The code follows the WordPress Coding Standards, and Plugin Check has nothing to say about it.

By opening a pull request you offer your change under the plugin's license, GPL-2.0-or-later.
