[[_TOC_]]

#### Introduction

Devel module contains helper functions and pages for Drupal developers and
inquisitive admins:

 - A block and toolbar for quickly accessing devel pages. Install drupal/navigation_extra_tools for core navigation module integration.
 - A local task tab added to entities to view their properties
 - Urls created to view the internal entity properties even when there is no menu tab, for example /devel/paragraph/n
 - Debug functions for inspecting a variable such as `dpm($variable)`
 - Debug a SQL query `dpq($query` or print a backtrace `ddebug_backtrace()`
 - A block for masquerading as other users (useful for testing)
 - A mail-system class which redirects outbound email to files
 - `dr` commands such as `fn-hook`, `fn-event`, `token`, `uuid`, and `devel-services`. They work in Drush 13 and 14 too.
 - *Devel Generate*. Bulk creates nodes, users, comment, taxonomy, media, menus, block content for development. Has
 `dr` commands such as `genc` and `genu`.

#### Permissions and production sites

Devel is a development tool. The recommended setup is to install it as a dev
dependency (`composer require --dev drupal/devel`), deploy with
`composer install --no-dev`, and exclude it from config export with
`$settings['config_exclude_modules'] = ['devel', 'devel_generate'];`.

Each Devel feature has its own permission, so you can grant only what is
needed:

| Permission | Allows |
|------------|--------|
| _Access developer information_ | Debug output (`dpm()`, `dpq()`, backtraces) and the read-only info pages (routes, services, events, elements, layouts, fields, entity types, theme registry) |
| _Access sensitive developer information_ | State values, session, container parameters and the Devel tabs of entities (shown regardless of entity access) |
| _Administer Devel settings_ | Devel settings and Devel toolbar settings |
| _View configuration via Devel_ | Read-only config editor (configuration can contain secrets) |
| _Edit configuration via Devel_ | Edit and delete any configuration. Equivalent to full administrative access |
| _Edit state via Devel_ | State editor |
| _Reinstall modules via Devel_ | Uninstall and reinstall modules. Deletes their data |
| _Use Devel maintenance actions_ | Clear caches, rebuild the router, run cron |
| _Switch users_ | Become any user |

If you do enable Devel on a production site, grant its permissions only to
trusted developers, and never grant _Edit configuration via Devel_,
_Edit state via Devel_ or _Reinstall modules via Devel_ there.

When upgrading to 5.6.0, a post update grants the new permissions to roles
that had the permissions which protected these features before. It changes
active config, so export your configuration after running updates; otherwise
the next config import removes the new permissions and those pages return 403.

#### Collaboration
- Chat with us at [#devel](https://drupal.slack.com/archives/C012WAW1MH6) on Drupal Slack.

#### Local Development
DDEV is configured with https://github.com/ddev/ddev-drupal-contrib for for easy
local development, test running, etc.

#### Version Compatibility
| Devel version | Drupal core | PHP  | Drush |
|---------------|-------------|------|-------|
| 5.6+          | 11.4+       | 8.4+ | 13.7+ |
| 5.5           | 10.4+       | 8.3+ | 13.7+ |
| 5.2-5.4       | 10+         | 8.1+ | 12+   |
| 5.0, 5.1      | 9,10        | 8.1+ | 11+   |
| 4.x           | 8.9+,9      | 7.2+ | 9+    |
| 8.x-2.x       | 8.x         | 7.0+ | 8+    |
