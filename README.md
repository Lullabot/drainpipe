# Drainpipe

Drainpipe is a Composer package that gives a Drupal project a working set of
build, test, and deployment tools in one install. Instead of copying scripts and
CI files from project to project, you install Drainpipe and keep them up to date
with `composer update`.

## Who it's for

Drainpipe is for teams who build and maintain Drupal sites, especially teams
looking after several sites who want them all to build, test, and deploy the
same way. It's a good fit if you:

- Use [DDEV](https://ddev.com/) for local development.
- Run CI on GitHub Actions, GitLab CI, or Bitbucket Pipelines.
- Host on Pantheon or Acquia, or deploy by pushing a built artifact to a git
  remote.

## What it solves

- **Deployments and configuration imports follow Drupal best practices.**
  `task drupal:update` runs `drush deploy`, so database updates, configuration
  import, and deploy hooks always run in the right order.
- **Easy deployment setup for Pantheon and Acquia.** Ready-made tasks and CI
  workflows handle building, packaging, and deploying, including Pantheon
  multidev and Acquia review app previews. For any other host, generic tasks
  build a clean artifact and push it to a git remote.
- **One command set, locally and in CI.** A scaffolded [Task](https://taskfile.dev/)
  file gives every project the same commands (`task build`, `task test:static`,
  `task drupal:update`), whether you run them in DDEV, in CI, or on a server.
- **Testing without the setup work.** Static checks (PHPCS, PHPStan, Twig,
  front-end linting) and functional tests (PHPUnit) come already
  configured, with CI workflows to run them on every pull request.
- **Security checks on every pull request.** `composer audit`, Drupal
  security advisories, secret scanning, and a readable diff of
  `composer.lock`, `package-lock.json`, and `yarn.lock` changes posted as review
  comments.
- **Pull request previews.** Generates [Tugboat](https://www.tugboatqa.com/)
  configuration from your DDEV setup, so previews match local development.
- **Front-end builds.** Sass and JavaScript compilation, including support for
  Single Directory Components.
- **Safer dependency updates.** [Renovate](https://docs.renovatebot.com/)
  presets tuned for Drupal core and contrib.

## What it doesn't do

- **Local environments other than DDEV.** DDEV is the only local environment
  Drainpipe integrates with, and we don't plan to add Lando, Docksal, or other
  tools. Drainpipe's tasks still run without DDEV (for example in CI or on a
  server), but the local setup, CI workflows, and Tugboat previews are built
  around DDEV.
- **Provisioning or managing hosting.** Drainpipe deploys code to an existing
  environment. It doesn't create servers, sites, or infrastructure.
- **Projects that aren't Drupal.** The tasks and checks assume a Composer-based
  Drupal site.

**Using a hosting provider we don't support yet?** We're open to adding
deployment support for more hosts. Please
[open an issue](https://github.com/Lullabot/drainpipe/issues) describing your
provider and how you deploy to it today.

## Installation

```sh
composer config extra.drupal-scaffold.gitignore true
composer config --json extra.drupal-scaffold.allowed-packages "[\"lullabot/drainpipe\", \"lullabot/drainpipe-dev\"]"
composer require lullabot/drainpipe
composer require lullabot/drainpipe-dev --dev
```

and if using DDEV, restart to enable the added features:
```sh
ddev restart
```

### Taskfile

Drainpipe will scaffold out various files, most importantly a `Taskfile.yml` in
the root of your repository. [Task](https://taskfile.dev/) is a task runner / build tool
that aims to be simpler and easier to use than, for example, GNU Make. Since
it's written in Go, Task is just a single binary and has no other dependencies.
It's also cross-platform with everything running through the same [shell interpreter](https://github.com/mvdan/sh).

Drainpipe installs the Task binary for you, no matter if you are using DDEV or
not. If you already have Task installed system-wide and are not using DDEV, your
installed binary will be linked from the `vendor/bin` directory.

You can see which tasks are available after installation by running
`./vendor/bin/task --list` or `ddev task --list` if you're running DDEV. To get
more information on a specific task e.g. what parameters it takes, you can run
`task [task name] --summary`.

`ddev task` passes arguments to Task as you type them, so quote them as in any
other shell command:

```sh
ddev task drupal:install -- --site-name="Example site"
```

The older form, with the whole command in one string
(`ddev task "composer:lock-diff from=HEAD~1"`), still works.

Your `Taskfile.yml` can be validated with JSON Schema:
```
curl -O https://taskfile.dev/schema.json
npx ajv-cli validate -s schema.json -d scaffold/Taskfile.yml
```

See [`.github/workflows/ValidateTaskfile.yml`](.github/workflows/ValidateTaskfile.yml)
for an example of this in use.

### Task version

Drainpipe installs the version of Task it was released with. To use another
version, set it in your project's `composer.json`:

```json
{
    "extra": {
        "drainpipe": {
            "task": {
                "version": "3.48.0"
            }
        }
    }
}
```

It must be an exact version, with or without a leading `v`. Drainpipe's tasks are
only tested with its default version.

Run `composer install` to apply it to `vendor/bin/task`,
`.ddev/web-build/taskfile`, and the generated Tugboat configuration. If you use
DDEV, then run `ddev restart` to rebuild the web image with that version.

To use the same version in other places, such as a production Docker image,
read it from `composer.json`:

```sh
composer config extra.drainpipe.task.version
```

A few cases to be aware of:
- A Task binary already installed at `/usr/local/bin/task` (or in the `PATH` on
  Windows) is still linked from `vendor/bin`, whatever its version.
- If you override Tugboat's `php-init.yml.twig` template, copy the "Install task"
  section from the current template so it uses this setting.

### Overriding files provided by drainpipe

Drupal scaffolds are core files automatically placed and updated in the project
root by `drupal/core-composer-scaffold` ([documentation](https://www.drupal.org/docs/develop/using-composer/using-drupals-composer-scaffold#toc_4)).

Scaffold files provided by Drainpipe are located in the main `scaffold` directory.

To determine where a file is placed, edit the `extra.drupal-scaffold` section in
`composer.json`. Check how each scaffolded file is defined in `/src/ScaffoldInstallerPlugin.php`.

A specific file scaffolding can be disabled by mapping it to false under the
`extra.drupal-scaffold.file-mapping` in the project `composer.json` file. This
prevents it from being created or overriden when running `composer install` or
`composer update`. Note Drainpipe workflows cannot be overridden.

```
{
  "extra": {
    "drupal-scaffold": {
      "file-mapping": {
        "[web-root]/robots.txt": false
      }
    }
  }
}
```

### Binaries

If you receive an error such as `exec format error: ./vendor/bin/task`, then
you may have the wrong binary for your architecture. If your architecture
wasn't detected correctly, please open an issue with the output of `php -r "echo php_uname('m');"`,
along with information on your hardware and operating system.

You can override the platform and processor with environment variables `DRAINPIPE_PLATFORM`
and `DRAINPIPE_PROCESSOR`. Valid platform values are `linux`, `darwin`, or `windows`,
and processors are `386`, `amd64`, or `arm64`. These correspond to builds of
upstream dependencies e.g. https://github.com/go-task/task/releases

### Tugboat

The Tugboat configuration file is not a static file; it is dynamically generated
based on your `.ddev/config.yaml` file. To see the implementation details, check
[/src/TugboatConfigPlugin.php](https://github.com/Lullabot/drainpipe/blob/main/src/TugboatConfigPlugin.php).

### Node JS

All Drainpipe components (DDEV, Github Actions, Tugboat) are configured to use
the same Node JS major version. This is set in the `.nvmrc` file, which is
scaffolded from the Drainpipe's root directory, but can be overriden to use a
different Node version.

## Renovate Presets

If you are using [Renovate](https://docs.renovatebot.com/) (for automated dependency updates) you can use/extend our Drupal presets by doing the following:

```
{
  "extends": [
    "group:drupal-core"
 ]
}
```

This preset provides safe automation with flexibility and control for teams maintaining Drupal applications, minimizing risk by requiring approval for major changes while accelerating security patches through the automerging of minor updates.


## Database Updates

The `drupal:update` command runs [`drush deploy`](https://www.drush.org/12.x/deploycommand/)
directly, per the [Lullabot ADR on Drupal build steps](https://architecture.lullabot.com/adr/20260313-drupal-build-steps/).

```
drush deploy
```

Sites that need to customize the deploy steps (e.g. running `config:import`
twice, or running `drush cron` after deploy) should replace the `drush deploy`
command using a site-level Drush command file. See the
[ADR](https://architecture.lullabot.com/adr/20260313-drupal-build-steps/) for a
full example.

## .env support

Drainpipe will add `.env` file support for managing environment variables.

**This is only used for locals** - other environments such as CI and production
should use their native environment variable mechanisms.

This consists of:
- Creation of a `.env` and `.env.defaults` file
- Default `Taskfile.yml` contains [dotenv support](https://taskfile.dev/usage/#env-files)
  _note: real environment variables will override these_
- Drupal integration via [`vlucas/phpdotenv`](https://packagist.org/packages/vlucas/phpdotenv)
  To enable this, add the following to your `composer.json`:
  ```
  "autoload-dev":
  {
    "files": [
      "vendor/lullabot/drainpipe/scaffold/env/dotenv.php"
    ]
  },
  ```
  **You will need to restart DDEV if you make any changes to `.env` or`.env.defaults`**

## SASS Compilation

This compiles CSS assets using [Sass](https://sass-lang.com/). It also supports
the following:
- Globbing
  ```
  // Base
  @use "sass/base/**/*";
  ```
- [Modern Normalizer](https://www.npmjs.com/package/modern-normalize)
- Autoprefixer configured through a [`.browserslistrc`](https://github.com/postcss/autoprefixer)
  file in the project root

### Setup
- Add @lullabot/drainpipe-sass to your project
  `yarn add @lullabot/drainpipe-sass` or `npm install @lullabot/drainpipe-sass`
- Edit `Taskfile.yml` and add `DRAINPIPE_SASS` in the `vars` section
  ```
  vars:
    DRAINPIPE_SASS: |
      web/themes/custom/mytheme/style.scss:web/themes/custom/mytheme/style.css
      web/themes/custom/myothertheme/style.scss:web/themes/custom/myothertheme/style.css
  ```
- Run `task sass:compile` to check it works as expected
- Run `task sass:watch` to check file watching works as expected
- Add the task to a task that compiles all your assets e.g.
  ```
  assets:
    desc: Builds assets such as CSS & JS
    cmds:
      - yarn install --immutable --immutable-cache --check-cache
      - task: sass:compile
      - task: javascript:compile
  assets:watch:
    desc: Builds assets such as CSS & JS, and watches them for changes
    deps: [sass:watch, javascript:watch]
  ```

### Single Directory Components

[Single Directory Components](https://www.drupal.org/docs/develop/theming-drupal/using-single-directory-components)
(SDC) load the CSS file that sits next to their `*.component.yml` file. Drainpipe
can find the sources in your components and compile them in place, so they don't
need to be listed one by one in `DRAINPIPE_SASS`.

- Make sure `@lullabot/drainpipe-sass` is up to date. `task sass:compile` fails
  with an error if the installed version doesn't support `DRAINPIPE_SDC`.
- Add `DRAINPIPE_SDC` to the `vars` section of `Taskfile.yml` with the
  directories to scan (use `docroot` instead of `web` if that's your docroot)
  ```
  vars:
    DRAINPIPE_SDC: |
      web/themes/custom
      web/modules/custom
  ```
- Every file inside a `components` directory is compiled to a `.css` file next
  to it:

  | Source                                         | Compiled to                               |
  |------------------------------------------------|-------------------------------------------|
  | `components/my_component/my_component.scss`    | `components/my_component/my_component.css` |
  | `components/my_component/my_component.pcss.css` | `components/my_component/my_component.css` |

  `.scss` files are compiled with Sass and PostCSS. Sass partials (files starting
  with `_`) are only compiled as part of the files that `@use` them.
  `.pcss.css` files (the convention used by Drupal core) are plain CSS processed
  only with PostCSS, for projects that don't use Sass.
- Both kinds of source get Autoprefixer and, with `task sass:compile`, are
  minified with cssnano. `task sass:watch` writes unminified output and picks up
  new components without restarting.
- `DRAINPIPE_SDC` and `DRAINPIPE_SASS` can be used together. If a file is listed
  in `DRAINPIPE_SASS`, that mapping takes precedence.
- Commit the sources and ignore the compiled files, e.g. in `.gitignore`:
  ```
  web/themes/custom/*/components/**/*.css
  web/themes/custom/*/components/**/*.css.map
  !web/themes/custom/*/components/**/*.pcss.css
  ```
  If some components use plain `.css` files that are not compiled, ignore only
  the compiled files of the components that have a source.

## JavaScript Compilation

JavaScript bundling support is via [esbuild](https://esbuild.github.io/).

### Setup

- Add @lullabot/drainpipe-javascript to your project
  `yarn add @lullabot/drainpipe-javascript` or `npm install @lullabot/drainpipe-javascript`
- Edit `Taskfile.yml` and add `DRAINPIPE_JAVASCRIPT` in the `vars section`
  ```
  DRAINPIPE_JAVASCRIPT: |
    web/themes/custom/mytheme/script.js:web/themes/custom/mytheme/script.min.js
    web/themes/custom/myotherthemee/script.js:web/themes/custom/myothertheme/script.min.js
  ```
  Source and target need to have the same basedir (web or docroot) due to being
  unable to provide separate entryNames.
  See https://github.com/evanw/esbuild/issues/224
- Run `task javascript:compile` to check it works as expected
- Run `task javascript:watch` to check file watching works as expected
- Add the task to a task that compiles all your assets e.g.
  ```
  assets:
    desc: Builds assets such as CSS & JS
    cmds:
      - yarn install --immutable --immutable-cache --check-cache
      - task: sass:compile
      - task: javascript:compile
  assets:watch:
    desc: Builds assets such as CSS & JS, and watches them for changes
    deps: [sass:watch, javascript:watch]
  ```

## Testing

This is provided by the separate [drainpipe-dev](https://github.com/Lullabot/drainpipe-dev)
package (so the development/testing dependencies aren't installed in production
builds).

### Static Tests

All the below static code analysis tests can be run with `task test:static`

| Test Type | Task Command             | Description                                                                                                                                                                                                                                                            |
|-----------|--------------------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Security  | task test:security       | Runs security checks for composer packages against the [FriendsOfPHP Security Advisory Database](https://github.com/FriendsOfPHP/security-advisories) and Drupal core and contributed modules against [Drupal's Security Advisories](https://www.drupal.org/security). |
| Lint      | task test:lint           | - YAML lint on `.yml` files in the `web` directory (`YAML_DIRS`)<br />- Twig lint on files in `web/modules/custom`, `web/profiles`, and `web/themes/custom` (`TWIG_DIRS`)<br />- `composer validate`<br />- Prettier, Stylelint and ESLint in each front-end directory (`FRONTEND_DIRS`). See [Front-end Linting](#front-end-linting). |
| PHPStan   | task test:phpstan        | Runs [PHPStan](https://phpstan.org/) with [mglaman/phpstan-drupal](https://github.com/mglaman/phpstan-drupal) on `web/modules/custom`, `web/themes/custom`, and `web/sites` at level 6.                                                                                 |
| PHPUnit   | task test:phpunit:static | Runs Unit tests in `web/modules/custom/**/tests/src/Unit` and `test/phpunit/**/Unit`                                                                                                                                                                                   |
| PHPCS     | task test:phpcs          | Runs PHPCS with Drupal coding standards provided by [Coder module](https://www.drupal.org/project/coder                                                                                                                                                                |


#### Front-end Linting

`task test:lint` and `task test:autofix` run front-end linters in each
directory listed in `FRONTEND_DIRS` (space-separated, default `.`, the
repository root). Each tool runs from inside that directory, so config files are
looked up there:

| Tool      | Runs when this file exists in the directory                                                                  |
|-----------|--------------------------------------------------------------------------------------------------------------|
| Prettier  | `.prettierrc.json`                                                                                           |
| Stylelint | `.stylelintrc.json`                                                                                          |
| ESLint    | `eslint.config.{js,mjs,cjs,ts,mts,cts}` or `.eslintrc.{json,js,cjs,yml,yaml}` (lint only, not autofix)        |

The package manager is detected from a `yarn.lock` or `package-lock.json` in
the directory or any parent up to the repository root, so a theme that is a
workspace of a root `package.json` works. Tools are run as binaries with
`yarn exec --` / `npm exec --no --`, so a `package.json` script with the same name
(e.g. `"prettier": "prettier -w ."`) is never invoked instead. Skipped tools
are reported in the output.

If your front-end toolchain lives in a theme, set `FRONTEND_DIRS` on the `test`
include in your `Taskfile.yml`:

```yaml
includes:
  test:
    taskfile: ./vendor/lullabot/drainpipe-dev/tasks/test.yml
    optional: true
    vars:
      FRONTEND_DIRS: web/themes/custom/mytheme
```

or pass it on the command line: `task test:lint FRONTEND_DIRS="web/themes/custom/mytheme"`.

#### PHPStan Baseline for Existing Codebases

Projects with pre-existing violations can generate a baseline file to suppress
them, so CI only fails on new code:

```
task test:phpstan:generate-baseline
git add phpstan.neon phpstan-baseline.neon
git commit -m "Add PHPStan level 6 baseline"
```

This creates `phpstan-baseline.neon` (the suppressed violations) and
`phpstan.neon` (which includes both `phpstan.neon.dist` and the baseline).
Commit both files. The baseline can be regenerated at any time as legacy
violations are resolved.

#### Altering PHP_CodeSniffer Configuration

- Create `phpcs.xml` to override the `phpcs.xml.dist` file with overrides being done in:
  ```
  <rule ref="phpcs.xml.dist">
  </rule>
  ```
- Edit `phpcs.xml` in the root of your project, e.g. to add an exclude pattern:
  ```
  <!-- Custom excludes -->
  <exclude-pattern>web/sites/sites.php</exclude-pattern>
  ```

#### Ignoring Files in the Untracked Files Check

`task test:static` includes a check for untracked or modified files in the working tree. If your project intentionally leaves certain files uncommitted (e.g. a local config file that must not be in version control), you can exclude them from this check via `composer.json`:

```json
"extra": {
    "drainpipe": {
        "untracked-ignore": [
            ".tugboat/config.yml"
        ]
    }
}
```

The `.ddev` directory is always excluded automatically.

### Functional Tests

Functional tests require some mechanism of creating a functing Drupal site to
test against. All the below tests can be run with `task test:functional`

#### PHPUnit
`task test:phpunit:functional`

Runs PHPUnit tests in:
- `web/modules/custom/**/tests/src/Kernel`
- `test/phpunit/**/Kernel`
- `web/modules/custom/**/tests/src/Functional`
- `test/phpunit/**/Functional`
- `web/modules/custom/**/tests/src/FunctionalJavascript`
- `test/phpunit/**/FunctionalJavascript`

You will need to make sure you have a working Drupal site before you're
able to run these.

`FunctionalJavascript` tests need a Selenium 4 Chrome service. The scaffolded
`phpunit.xml` expects it at `http://chrome:4444`; change `MINK_DRIVER_ARGS_WEBDRIVER`
there if yours is elsewhere. Drupal 10's WebDriver client does not work with Selenium 4,
so on Drupal 10 skip these tests or run them against chromedriver directly.

### Autofix

`task test:autofix` attempts to autofix any issues discovered by tests: PHPCS
errors with PHPCBF, Twig with twig-cs-fixer, and Prettier and Stylelint
(`--write` / `--fix`) in each front-end directory.

## Hosting Provider Integration

### Generic

Generic helpers for deployments can be found in [`tasks/snapshot.yml`,](tasks/snapshot.yml)
[`tasks/deploy.yml`](tasks/deploy.yml), and [`tasks/drupal.yml`](tasks/drupal.yml)

|                                    |                                                                               |
|------------------------------------|-------------------------------------------------------------------------------|
| `task deploy:git`                  | Pushes a directory to a git remote                                            |
| `task drupal:composer:development` | Install composer dependencies                                                 |
| `task drupal:composer:production`  | Install composer dependencies without devDependencies                         |
| `task drupal:export-db`            | Exports a database fetched with a *:fetch-db command                          |
| `task drupal:import-db`            | Imports a database fetched with a *:fetch-db command                          |
| `task drupal:install`              | Runs the site installer                                                       |
| `task drupal:maintenance:off`      | Turn off Maintenance Mode                                                     |
| `task drupal:maintenance:on`       | Turn on Maintenance Mode                                                      |
| `task drupal:update`               | Run Drupal update tasks after deploying new code                              |
| `task snapshot:archive`            | Creates a snapshot of the current working directory and exports as an archive |
| `task snapshot:directory`          | Creates a snapshot of the current working directory                           |

#### Importing/Exporting Databases

Databases are by default fetched to `/var/www/html/files/db/db.sql.gz`, this can
be overridden with a [variable](https://taskfile.dev/usage/#variables) in Task:
```
`task drupal:import-db DB_DIR="/var/www/htdocs"`
```

#### Snapshots

When creating a snapshot of the current working directly files can be excluded
using a `.drainpipeignore` file in the root of the repository that uses the same
format as `.gitignore`, e.g.
```
# Files that won't be deployed to Pantheon
/.ddev
/.github
/.yarn
/files/db
/tests
/.env
/.env.defaults
/README.md
/Taskfile.yml
*.sql
*.sql.gz
```

This folder can then be deployed to a remote service either as an archive, or
pushed to a git remote with `task deploy:git`.

Snapshots never copy `.git` directories or files, and paths excluded by
`.drainpipeignore` (such as `node_modules`, `.yarn`, or `.ddev`) are skipped
while the project is copied, so they don't use temporary disk space. This uses
`rsync` when it is installed. Without `rsync`, only top-level excluded paths are
skipped during the copy. The output is the same either way.

`task snapshot:directory` and `task snapshot:archive` require `bash`. Alpine-based
images don't include it by default, so install it first, e.g. `apk add bash`.

### Pantheon

Pantheon specific tasks are contained in [`tasks/pantheon.yml`](tasks/pantheon.yml).
When any Pantheon CI configuration is present in `composer.json`, Drainpipe automatically adds the following to your `Taskfile.yml`'s `includes` section. You can also add it manually:
```yml
includes:
  pantheon:
    taskfile: ./vendor/lullabot/drainpipe/tasks/pantheon.yml
    optional: true
```
|                          |                                                                             |
|--------------------------|-----------------------------------------------------------------------------|
| `task pantheon:fetch-db` | Fetches a database from Pantheon. Set `PANTHEON_SITE_ID` in Taskfile `vars` |
|                          | and optionally `ENVIRONMENT` to override the default value of `live`        |

See below for CI specific integrations for hosting providers.

When using Pantheon with Drainpipe, the Pantheon site should be configured to
override some of Pantheon's default behaviors. Because Drainpipe installs
composer dependencies, Pantheon's [Integrated Composer](https://docs.pantheon.io/guides/integrated-composer)
should be disabled. Add `build_step: false` to your pantheon.yml file:
```yml
---
api_version: 1
build_step: false
```

Additionally, Pantheon sites start with "[Autopilot](https://docs.pantheon.io/guides/autopilot)",
which provides updates from the Drupal upstream. Usually this feature
conflicts with an external Git repository such as GitHub or GitLab. It is
recommended to disable this by setting an empty upstream with terminus.
```
ddev ssh
terminus site:upstream:set [site_name] empty
```

The scaffolded `pantheon.yml` blocks web access to the Drupal installer and
`update.php` with [`protected_web_paths`](https://docs.pantheon.io/pantheon-yml#protected-web-paths),
as recommended in [Securing the installer](https://www.drupal.org/docs/administering-a-drupal-site/security-in-drupal/securing-the-installer-installphp).
Run database updates with `drush updatedb` (or `task drupal:update`) instead.
Drainpipe never modifies an existing `pantheon.yml`, but it warns when these
paths are missing:
```yml
protected_web_paths:
  - /core/install.php
  - /install.php
  - /update.php
```
Paths listed in `pantheon.upstream.yml` count too, unless `pantheon.yml` sets
`protected_web_paths_override: true`. To silence the warning, set
`extra.drainpipe.protected-web-paths` to `false` (see
[Protected web paths](#protected-web-paths)).

#### Pantheon Systems: Drupal Integrations

`pantheon-systems/drupal-integrations` is a package that provides essential Pantheon functionality. It is strongly recommended to install it.

```
composer require pantheon-systems/drupal-integrations
```

### Acquia

Acquia specific tasks are contained in [`tasks/acquia.yml`](tasks/acquia.yml).
Add the following to your `Taskfile.yml`'s `includes` section to use them:
```yml
includes:
  acquia:
    taskfile: ./vendor/lullabot/drainpipe/tasks/acquia.yml
    optional: true
```
|                        |                                                                                                                                                                |
|------------------------|----------------------------------------------------------------------------------------------------------------------------------------------------------------|
| `task acquia:fetch-db` | Fetches a database from Acquia. Set `ACQUIA_ENVIRONMENT_ID` in Taskfile `vars`, along with `ACQUIA_API_KEY` and `ACQUIA_API_SECRET` as environment variables |

> ⚠️ **Beta Notice**: The Acquia integration is currently in beta. While we strive to maintain stability, you may encounter unexpected issues. Please report any problems you encounter through our issue tracker.

To enable auto configuration of Acquia Cloud settings:
```json
"extra": {
    "drainpipe": {
        "acquia": {
            "settings": true
        },
    }
}
```

#### Protected web paths

When Acquia is configured (`extra.drainpipe.acquia`, or Acquia GitHub Actions
or Bitbucket Pipelines), Drainpipe adds a managed block to the top of the web
root `.htaccess` that returns 403 for `/core/install.php`, `/install.php` and
`/update.php`, as recommended in [Securing the installer](https://www.drupal.org/docs/administering-a-drupal-site/security-in-drupal/securing-the-installer-installphp).
Run database updates with `drush updatedb` (or `task drupal:update`) instead.

The block is re-applied after `drupal/core-composer-scaffold` rewrites
`.htaccess` on every `composer install` and `composer update`. Running
`composer drupal:scaffold` on its own removes it until the next install.

To opt out, set `protected-web-paths` to `false`. On Acquia this removes an
existing block, and on Pantheon it silences the missing-paths warning. The
setting goes directly under `extra.drainpipe`, not under `acquia`, so opting out
doesn't enable Acquia support:
```json
"extra": {
    "drainpipe": {
        "protected-web-paths": false
    }
}
```

## GitHub Actions Integration

Add the following to `composer.json` for generic GitHub Actions that will be
copied to `.github/actions/drainpipe` in your project:
```json
"extra": {
  "drainpipe": {
    "github": []
  }
}
```

They are composite actions which can be used in any of your workflows e.g.
```
- uses: ./.github/actions/drainpipe/set-env

- name: Install and Start DDEV
  uses: ./.github/actions/drainpipe/ddev
  with:
    git-name: Drainpipe Bot
    git-email: no-reply@example.com
    ssh-private-key: ${{ secrets.SSH_PRIVATE_KEY }}
    ssh-known-hosts: ${{ secrets.SSH_KNOWN_HOSTS }}
```

Tests can be run locally with [act](https://github.com/nektos/act):
```
# Turn off ddev so it doesn't get confused between your real host and the
# "host" inside of act. Do this again and when done and you want to run
# the app on your host again.
ddev poweroff

# Windows
act -P ubuntu-latest=ghcr.io/catthehacker/ubuntu:runner-latest -j Static-Tests

# Mac with Docker Desktop
act --container-options "--group-add $(stat -f %g /var/run/docker.sock)" \
  -P ubuntu-latest=ghcr.io/catthehacker/ubuntu:runner-latest \
  -j Static-Tests

# Mac with OrbStack
export DOCKER_HOST=$(docker context inspect --format '{{.Endpoints.docker.Host}}')
act --container-options "--group-add $(stat -f %g ~/.orbstack/run/docker.sock)" \
  -P ubuntu-latest=ghcr.io/catthehacker/ubuntu:runner-latest \
  -j Static-Tests

# Mac with Lima
# Act gets confused with socket permissions. Run act from inside the lima VM.
# Run `lima` to shell into the VM, then install act following the docs or from
# https://github.com/nektos/act/releases.
# As well, comment out the chown in `.github/actions/drainpipe/ddev/action.yml`.
act  --container-options "--group-add $(stat -c %g /var/run/docker.sock)" \
  -P ubuntu-latestt=ghcr.io/catthehacker/ubuntu:runner-latest \
  -j Static-Tests

# Linux
act --container-options "--group-add $(stat -c %g /var/run/docker.sock)" \
  -P ubuntu-latest=ghcr.io/catthehacker/ubuntu:runner-latest \
  -j Static-Tests

# Using an alternate image like WarpBuild
`-P warp-ubuntu-latest-x64-2x-spot=ghcr.io/catthehacker/ubuntu:runner-latest`.
```

### Tests

Workflows for running static and functional tests can be added with the following
configuration:
```json
"extra": {
  "drainpipe": {
    "github": ["TestStatic", "TestFunctional"]
  }
}
```

The build process for the functional tests will use `task build:ci:functional`,
falling back to `task build:dev`, and then `task build`. The static tests
should not require a build step.

These workflow files will continue to be managed by Drainpipe and cannot be
overridden. If you wish to do so then it's recommended you maintain your own
workflows for testing.

### Security

```json
"extra": {
  "drainpipe": {
    "github": ["Security"]
  }
}
```

Runs security checks for composer packages and Drupal contrib, as well as posting
a diff of `composer.lock` and a report of active and ignored Composer advisories
as review comments. Both run in a single `Security` job, so DDEV is only started
once.

Security checks rely on `composer audit`. This means `test:security` task will
exit with error if your dependencies have known vulnerabilities. Sometimes, this
is not desirable: think of a component which is required by Drupal core - you
can not upgrade it directly, because it is pinned to a specific version by Drupal
in the first place. To prevent these kind of situations from failing the security
check, you can configure `composer audit` to ignore specific vulnerabilities
when scanning your dependencies. To do so, the simplest way is to modify your
`composer.json` file to add a list of vulnerabilities that should not trigger an
error when running `test:security`:

```json
"config": {
    "audit": {
        "ignore": ["CVE-1234", "GHSA-xx", "PKSA-yy"]
    }
}
```

For more details about how to configure the ignore feature for `composer audit`,
check the [Composer docs](https://getcomposer.org/doc/06-config.md#ignore).

#### npm audit

`composer audit` does not cover front-end dependencies. If your project builds
or ships assets from a `package.json` (for example a custom theme), list those
package directories under `NpmAudit` to have the Security workflow audit them
too:

```json
"extra": {
    "drainpipe": {
        "github": {
            "Security": true,
            "NpmAudit": ["web/themes/custom/mytheme"]
        }
    }
}
```

The `Npm-Audit` job runs `npm audit --package-lock-only` in each listed
directory, so no `npm install` is needed and a stale `node_modules` cannot
affect the result. Each directory must contain a `package-lock.json` (or
`npm-shrinkwrap.json`). Results are posted as a sticky pull request comment and
added to the job summary.

Directories are listed explicitly rather than discovered so that leftover or
unused lock files elsewhere in the repository don't add noise. Like the
Composer audit comment, the job reports vulnerabilities but does not fail the
build. npm settings in a directory's `.npmrc` (for example `omit=dev`) apply to
its audit. If `NpmAudit` is not set, the job does nothing.

The Security workflow also includes a [Zizmor](https://woodruffw.github.io/zizmor/)
static analysis job (`ZizmorAnalysis`) that scans your GitHub Actions workflow
files for security issues. Zizmor results are uploaded to GitHub's code scanning
dashboard, which requires [Code Security](https://docs.github.com/en/code-security/getting-started/github-security-features)
to be enabled for your repository. If it is not enabled, the `ZizmorAnalysis`
job will fail with: _"Code Security must be enabled for this repository to use
code scanning."_

The Security workflow also includes a [Gitleaks](https://github.com/gitleaks/gitleaks)
job (`Gitleaks`) that scans every PR and push to the default branch for accidentally
committed secrets — API keys, tokens, credentials, and similar sensitive values.
Findings are uploaded to GitHub's code scanning dashboard under the **Gitleaks**
category.

**Suppressing false positives**: Drainpipe scaffolds a `.gitleaks.toml` at the
project root that pre-configures allowlists for patterns common in Drupal
projects (contributed modules, Drupal core, GitHub Actions template expressions,
and placeholder values). Add `[[allowlists]]` blocks to that file to suppress
additional false positives specific to your project. Use `[extend]` with
`useDefault = true` to inherit all default rules and layer your allowlists on top:

```toml
[[allowlists]]
description = "Allow example values in documentation"
regexes = [
  '''(?i)example''',
  '''(?i)replace[-_.]?me''',
]

[[allowlists]]
description = "Allow test fixtures"
paths = [
  '''tests/fixtures/''',
]
```

**Recommended: one-time full history scan**: When first adopting Gitleaks, run a
scan of your full git history to check for secrets that may already be committed:

```sh
# Ensure you have a full clone (not shallow)
git fetch --unshallow

# Scan full history and save results to a JSON report
gitleaks detect --source . --report-format json --report-path gitleaks-history.json
```

Review `gitleaks-history.json` and for each finding: rotate any credentials that
are still valid; for false positives, add the pattern to `.gitleaks.toml`. Note
that rewriting git history to remove secrets is disruptive — rotating the
credential is the most effective remediation.

### NPM & Yarn Lockfile Diff

Post a sticky comment in the Pull Request with a markdown table of any changes
detected in `yarn.lock` or `package-lock.json` files.

```json
"extra": {
    "drainpipe": {
        "github": {
            "LockfileDiff": true
        }
    }
}
```

With `true`, only lockfiles in the repository root are checked. If your project
has other Node projects with their own lockfile, such as a custom theme, list
each directory instead. Include `"."` to keep checking the root:

```json
"extra": {
    "drainpipe": {
        "github": {
            "LockfileDiff": [".", "web/themes/custom/mytheme"]
        }
    }
}
```

Each `yarn.lock` or `package-lock.json` in a listed directory that changes in a
pull request gets its own comment, titled with the lockfile's path. Lockfiles in
directories that aren't listed are ignored, so leftover or unused lockfiles
don't add noise.

### Pantheon

To scaffold Pantheon composite actions for use in your own workflows (without a managed review app
workflow), add `"Actions"`:

```json
"extra": {
    "drainpipe": {
        "github": {
            "pantheon": ["Actions"]
        }
    }
}
```

This scaffolds `.github/actions/drainpipe/pantheon/` (setup-terminus, push, clone-env, update,
review) along with `pantheon.yml` and `.drainpipeignore`, without installing any workflow file.
Use this when you manage your own deployment workflow and want Drainpipe's composite actions as
building blocks.

To enable deployment of Pantheon Review Apps (Multidev environments per pull request):

- Add the following to `composer.json`:
  ```json
  "extra": {
      "drainpipe": {
          "github": {
              "pantheon": ["ReviewApps"]
          }
      }
  }
  ```
  `ReviewApps` implicitly includes `Actions` — you do not need to list both.
- Run `composer install` to install the workflow to `.github/workflows`
- [Create a `build multidev` label](https://docs.github.com/en/issues/using-labels-and-milestones-to-track-work/managing-labels#creating-a-label)
  in your GitHub repository. The workflow triggers when this label is added to a pull request,
  and re-runs on subsequent commits while the label is present.
  - If you want the multidev build to run on **every** pull request automatically, add the
    `build multidev` label to your [pull request template](https://docs.github.com/en/communities/using-templates-to-encourage-useful-issues-and-pull-requests/creating-a-pull-request-template-for-your-repository).
- Add the following [variables to your GitHub repository](https://docs.github.com/en/actions/learn-github-actions/variables#creating-configuration-variables-for-a-repository):
    - `PANTHEON_SITE_NAME` The canonical site name in Pantheon
    - `TERMINUS_PLUGINS` (optional) Comma-separated list of Terminus plugins to be available
    - `TERMINUS_TIMEOUT_LIMIT` (optional) Number of seconds that terminus will wait until timeout. Defaults to 600
    - `PANTHEON_CLONE_FROM` (optional) The environment to clone from when creating multidev sites. Defaults to 'live'
    - `PANTHEON_SKIP_WIPE_MULTIDEV` (optional) Set to `'true'` to skip wiping and re-cloning the multidev's database and files on each push. When the multidev does not yet exist it is still created with a full content clone from the source environment; only subsequent pushes skip the clone. Defaults to `'false'` (always wipe and re-clone). See [Multidev content cloning performance](#multidev-content-cloning-performance).
- Add the following [secrets to your GitHub repository](https://docs.github.com/en/codespaces/managing-codespaces-for-your-organization/managing-development-environment-secrets-for-your-repository-or-organization#adding-secrets-for-a-repository):
    - `TERMINUS_MACHINE_TOKEN` See https://pantheon.io/docs/terminus/install#machine-token
    - `SSH_PRIVATE_KEY` A private key of a user which can push to Pantheon
    - `SSH_KNOWN_HOSTS` The result of running `ssh-keyscan -H -p 2222 codeserver.dev.$PANTHEON_SITE_ID.drush.in`
    - `PANTHEON_REVIEW_USERNAME` (optional) A username for HTTP basic auth
    - `PANTHEON_REVIEW_PASSWORD` (optional) The password to lock the site with
    - `PANTHEON_REVIEW_RUN_INSTALLER` (optional) Set to `"true"` to run `site:install --existing-config` instead of `drupal:update` when deploying

The deploy steps delegate to `task pantheon:prepare-multidev`, `task pantheon:drupal-update`, and `task pantheon:lock-env` in [`tasks/pantheon.yml`](tasks/pantheon.yml) — customize behavior there.

### Async deploy with Quicksilver

By default, the review app job blocks the CI runner for up to 10 minutes while it waits for
Pantheon to finish syncing code (`terminus workflow:wait`). The `AsyncDeploy` option eliminates
this wait by splitting the job in two:

- **Job 1 (Push):** builds the project, creates the multidev, pushes code to Pantheon, then exits
  immediately. The CI runner is released within a few minutes. The GitHub Deployment remains
  `in_progress`.
- **Pantheon** syncs code internally and fires the `sync_code` Quicksilver hook.
- **Quicksilver script** (PHP running on Pantheon): detects the `pr-NNN` multidev pattern, reads
  secrets from Pantheon Secrets, and fires a `repository_dispatch` event to GitHub.
- **Job 2 (Post-deploy):** triggered by the webhook — runs `terminus aliases`, `drush update` (or
  `task update`), and marks the GitHub Deployment as `success`.

#### Enabling async deploy

Add `"AsyncDeploy"` alongside `"ReviewApps"` in your `composer.json`:

```json
"extra": {
    "drainpipe": {
        "github": {
            "pantheon": ["ReviewApps", "AsyncDeploy"]
        }
    }
}
```

Then run `composer install`. The following files are scaffolded or replaced:

- `.github/workflows/PantheonReviewApps.yml` — replaced with the async variant (exits after git push)
- `.github/workflows/PantheonReviewAppsPostDeploy.yml` — new post-deploy workflow triggered by Quicksilver
- `web/private/scripts/drainpipe_notify_github.php` — Quicksilver script that fires the webhook

> **DDEV vs. bare runner:** Drainpipe automatically selects the right workflow variant. If
> `.ddev/config.yaml` is present in your project, the DDEV-based workflow is scaffolded and the
> build runs inside DDEV as usual. If DDEV is not configured, the bare-runner variant is used
> instead — in this case your `task build` target must be executable on a standard
> `ubuntu-24.04` runner without any system dependencies provided by DDEV (e.g. specific PHP
> extensions, Node versions, or services).

#### Manual step: add the Quicksilver hook to `pantheon.yml`

Drainpipe does not auto-edit `pantheon.yml` because it is version-controlled and site-specific.
Add the following to your site's `pantheon.yml`:

```yaml
workflows:
  sync_code:
    after:
      - type: webphp
        description: Notify CI after Pantheon code sync
        script: private/scripts/drainpipe_notify_github.php
```

> **Important:** the path is `private/scripts/` — **not** `web/private/scripts/`. Pantheon resolves
> this path relative to the web root when `web_docroot: true` is set. Using the `web/` prefix is a
> common misconfiguration that silently prevents the hook from running.

#### Set Pantheon secrets (once per site)

The Quicksilver script reads credentials from Pantheon Secrets at runtime using
`pantheon_get_secret()`. Set them with Terminus before the first deployment:

```bash
terminus secret:set <site> drainpipe_github_token <PAT-with-repo-scope>
terminus secret:set <site> drainpipe_github_repo  owner/repo
```

> **Note:** `GITHUB_TOKEN` (the automatic Actions token) cannot be used here because Quicksilver
> runs outside GitHub's infrastructure. You must create a [personal access token](https://github.com/settings/tokens)
> with `repo` scope.

> **Note:** `terminus secret:set` requires the
> [`terminus-secrets-manager-plugin`](https://github.com/pantheon-systems/terminus-secrets-manager-plugin)
> to be installed wherever Terminus runs (CI runner or local workstation). You can make it
> available in CI by adding it to the `TERMINUS_PLUGINS` repository variable.

#### GitHub checks behaviour

This is an important difference from the default blocking mode:

| | Blocking mode | Async mode |
|---|---|---|
| **Job 1** | Appears as a PR check; can block merging | Appears as a PR check; can block merging |
| **Job 2** | N/A (single job) | **Does NOT appear as a PR check** — only visible in the GitHub Deployments panel (environment badge) and the Actions tab |

In async mode, a failure in Job 2 (e.g. `drush update` fails) will **not** block a merge even if
the review app check is set as required in branch protection. Monitor the Deployments panel on
the PR to confirm Job 2 succeeds before merging.

#### Monitoring and troubleshooting

The async pipeline has six observable states. The table below explains each and where to find logs.

| State | What you see | Where to look |
|-------|-------------|---------------|
| **Job 1 fails** (build or git push error) | PR check fails; deployment marked `failure` | Job 1 CI run — click "View deployment" in the PR Deployments panel |
| **Pantheon sync fails** (internal error after push) | Deployment stays `in_progress`, then auto-resolved to `error` by the watchdog | Pantheon dashboard → site → multidev → Workflows tab; or run `terminus workflow:list <site>.<env>` locally |
| **Quicksilver fires but fails** (bad secrets, network, non-2xx response) | Same as above | Pantheon dashboard → Workflows tab (Quicksilver `echo` output is in the workflow log) |
| **Dispatch accepted but Job 2 doesn't start** | Same as above | Pantheon dashboard confirms sync succeeded; check Actions tab → PantheonReviewAppsPostDeploy runs |
| **Job 2 fails** (drush update error, etc.) | Deployment marked `failure` | Job 2 CI run — click "View deployment" in the PR Deployments panel |
| **Job 2 succeeds** | Deployment marked `success` with environment URL | Deployment panel shows ready; "View deployment" links to the Job 2 run |

> **`log_url` on every status**: each deployment status update now carries a `log_url` pointing
> directly to the CI run that created it. The "View deployment" link in the PR Deployments panel
> always takes you to the relevant logs.

> **Job 1 step summary**: when Job 1 exits in async mode it writes a summary to the Actions job
> page with a direct link to the Pantheon dashboard workflow logs and the `terminus workflow:list`
> command for local diagnosis.

##### Watchdog

The scaffolded `PantheonReviewAppsWatchdog.yml` workflow runs every 30 minutes and automatically
resolves deployments stuck in `in_progress`. When a deployment has been `in_progress` longer than
the threshold, the watchdog:

1. Queries Terminus for the most recent Pantheon workflow status on that multidev
2. If the sync **failed** → marks the deployment `error` and describes the failure
3. If the sync **succeeded** but Job 2 never ran → marks `error` and points to the Quicksilver/dispatch path as the likely failure point
4. If the sync is still **running** → leaves the deployment alone (not stale yet)

The threshold defaults to 20 minutes and can be overridden with a repository variable:

```
PANTHEON_ASYNC_WATCHDOG_THRESHOLD_MINUTES=30
```

You can also trigger the watchdog manually via `workflow_dispatch` with a custom `threshold_minutes` input.

#### Concurrency

If a developer pushes twice in quick succession, a second Quicksilver event fires while Job 2 is
still running. The `cancel-in-progress: true` concurrency group on the post-deploy workflow cancels
the older Job 2 automatically — only the latest sync triggers a Drush update.

### Acquia

To add Acquia specific GitHub actions, add the following to `composer.json`:
  ```json
  "extra": {
      "drainpipe": {
          "github": {
              "acquia": ["Deploy"]
          }
      }
  }
  ```
Then run `composer install`. A Deploy to Acquia workflow at `.github/workflows/AcquiaDeploy.yml` will be added (with its dependent actions).

After the Github Actions Integration is merged, you can deploy to Acquia using the UI or the Github CLI (gh).

**Github repository settings**

In your Github repository settings you need to create the following:
- Repository Variables
  - To identify the project we are deploying (same value of the AH_SITE_GROUP environment value)
    - ACQUIA_SITE_GROUP
- Repository Secrets
  - To use Acquia CLI (acli) to interact with [Acquia's Cloud Platform](https://docs.acquia.com/acquia-cloud-platform/add-ons/acquia-cli/start)
    - ACQUIA_API_KEY
    - ACQUIA_API_SECRET
  - To push code to your Acquia repository
    - ACQUIA_SSH_PRIVATE_KEY

**Task settings**

When a deployment is made, you must run your own code _before_ and _after_ the deployment. To do so, define your in your `/Taskfile.yml` the following:

- **acquia:deploy:before**

  ```
    acquia:deploy:before
      desc: "Before the code is deployed to Acquia, run these commands on the GitHub Actions runner"
      cmds:
        # This task is run on the GitHub Actions runner
        # It is a good moment to run tasks like build
        # so we can later create the artifact for the Acquia environment.
        - task: build
  ```
- **acquia:deploy:after**

  Runs after the code is switched on the Acquia environment and before
  `drupal:update` is called automatically by Drainpipe. Use this for any steps
  that must happen between the code switch and the Drupal update, such as
  enabling maintenance mode or syncing files from another environment.

  ```
    acquia:deploy:after:
      desc: "After the code is switched on the Acquia environment, run these commands"
      cmds:
        # This task runs on the Acquia environment. The site alias is passed
        # automatically so commands like drush run against the correct environment.
        - task: drupal:maintenance:on
  ```

## GitLab CI Integration

Add the following to `composer.json` for GitLab helpers:
```json
"extra": {
  "drainpipe": {
    "gitlab": []
  }
}
```

This will import [`scaffold/gitlab/Common.gitlab-ci.yml`](scaffold/gitlab/Common.gitlab-ci.yml),
which provides helpers that can be used in GitLab CI with [includes and
references](https://docs.gitlab.com/ee/ci/yaml/yaml_specific_features.html#reference-tags),
or `scaffold/gitlab/DDEV.gitlab-ci.yml` if you are using DDEV.

```
include:
  - local: '.gitlab/drainpipe/DDEV.gitlab-ci.ymll'

variables:
  DRAINPIPE_DDEV_GIT_EMAIL: drainpipe-bot@example.com
  DRAINPIPE_DDEV_GIT_NAME: Drainpipe Bot

build:
  stage: build
  interruptible: true
  script:
    - !reference [.drainpipe_setup_ddev, script]
    - composer install
    - ddev restart
    - ddev drush site:install minimal -y
    - echo "\$settings['config_sync_directory'] = '../config';" >> web/sites/default/settings.php
    - ddev drush config:export -y
    - ddev task update
```

Available variables are:

| Variable                          |                                                                                                                                    |
|-----------------------------------|------------------------------------------------------------------------------------------------------------------------------------|
| DRAINPIPE_DDEV_SSH_PRIVATE_KEY    | SSH private key used for e.g. committing to git                                                                                    |
| DRAINPIPE_DDEV_SSH_KNOWN_HOSTS    | The result of running e.g. `ssh-keyscan -H -p 2222 codeserver.dev.$PANTHEON_SITE_ID.drush.in`                                              |
| DRAINPIPE_DDEV_GIT_EMAIL          | E-mail address to use for git commits                                                                                              |
| DRAINPIPE_DDEV_GIT_NAME           | Name to use for git commits                                                                                                        |
| DRAINPIPE_DDEV_COMPOSER_CACHE_DIR | Set to "false" to disable composer cache dir, or another value to override the default location of .ddev/.drainpipe-composer-cache |
| DRAINPIPE_DDEV_VERSION            | Install a specific version of DDEV instead of the latest                                                                           |

### Security

Runs `composer audit` and posts a composer lock diff as a merge request comment.
Requires `GITLAB_ACCESS_TOKEN` variable to be set with `api` scope.

```json
"extra": {
    "drainpipe": {
        "gitlab": ["Security"]
    }
}
```

### Pantheon

To enable deployment of Pantheon Review Apps (Multidev environments per merge request):

- Add the following to `composer.json`:
  ```json
  "extra": {
      "drainpipe": {
          "gitlab": {
              "pantheon": ["Deploy", "ReviewApps"]
          }
      }
  }
  ```
  Use `"Deploy"` alone if you only want the Terminus setup helpers without the full review app
  pipeline. Use both `"Deploy"` and `"ReviewApps"` for full Multidev support.
- Run `composer install` to install the CI files to `.drainpipe/gitlab/`. If no `.gitlab-ci.yml`
  exists, an example one will be created for you.
- Add the following [variables to your GitLab repository](https://docs.gitlab.com/ee/ci/variables/#for-a-project):
  - `PANTHEON_SITE_NAME` The canonical site name in Pantheon
  - `PANTHEON_SITE_ID` The Pantheon site UUID, used to construct the SSH remote URL
  - `PANTHEON_GIT_REMOTE` The Pantheon git remote URL e.g. `ssh://codeserver.dev.$PANTHEON_SITE_ID@codeserver.dev.$PANTHEON_SITE_ID.drush.in:2222/~/repository.git`
  - `TERMINUS_MACHINE_TOKEN` See https://pantheon.io/docs/terminus/install#machine-token (enable the _Mask variable_ checkbox)
  - `SSH_PRIVATE_KEY` A private key of a user which can push to Pantheon (enable the _Mask variable_ checkbox)
  - `SSH_KNOWN_HOSTS` The result of running `ssh-keyscan -H -p 2222 codeserver.dev.$PANTHEON_SITE_ID.drush.in` (enable the _Mask variable_ checkbox)
  - `GIT_EMAIL` Email address to use for git commits
  - `GIT_USERNAME` Username to use for git commits
  - `GITLAB_ACCESS_TOKEN` A GitLab access token with `api` scope, used by the scheduled multidev cleanup job
  - `TERMINUS_PLUGINS` (optional) Comma-separated list of Terminus plugins to be available
  - `TERMINUS_TIMEOUT_LIMIT` (optional) Number of seconds that terminus will wait until timeout. Defaults to 600
  - `PANTHEON_CLONE_FROM` (optional) The environment to clone from when creating multidev sites. Defaults to `dev`
  - `REVIEW_APP_BASIC_AUTH` (optional) Basic auth credentials prepended to the review app URL e.g. `user:password@`
  - `PANTHEON_REVIEW_USERNAME` (optional) A username for HTTP basic auth. When set alongside `PANTHEON_REVIEW_PASSWORD`, the multidev is locked with `terminus lock:enable` after deployment
  - `PANTHEON_REVIEW_PASSWORD` (optional) The password to lock the site with
  - `PANTHEON_MULTIDEV_RUN_INSTALLER` (optional) Set to `"true"` to run `site:install --existing-config` instead of `drupal:update` when deploying
  - `PANTHEON_SKIP_WIPE_MULTIDEV` (optional) Set to `"true"` to skip wiping the multidev's database and files on each push, preserving its state. When the multidev does not yet exist it is still created with a full content clone from the source environment; only subsequent pushes skip the clone. Defaults to `"false"` (always wipe and re-clone). See [Multidev content cloning performance](#multidev-content-cloning-performance).

This will setup Merge Request deployment to Pantheon Multidev environments. See
[scaffold/gitlab/gitlab-ci.example.yml] for an example. You can also just
include `"Deploy"` which will give you helpers that you can include and reference for tasks
such as setting up [Terminus](https://pantheon.io/docs/terminus). See
[scaffold/gitlab/Pantheon.gitlab-ci.yml](scaffold/gitlab/Pantheon.gitlab-ci.yml).

The deploy steps delegate to `task pantheon:prepare-multidev`, `task pantheon:drupal-update`, and `task pantheon:lock-env` in [`tasks/pantheon.yml`](tasks/pantheon.yml) — customize behavior there.

## Bitbucket Pipelines Integration

Add the following to `composer.json` to enable Bitbucket Pipelines support:

```json
"extra": {
  "drainpipe": {
    "bitbucket": []
  }
}
```

### PHP extensions

The pipeline image (`php:8.5-cli`) includes only a minimal set of PHP extensions. Before running `composer install`, `setup-php.sh` automatically detects missing extensions by running `composer check-platform-reqs` against `composer.lock` and installs them via [`mlocati/docker-php-extension-installer`](https://github.com/mlocati/docker-php-extension-installer).

To ensure an extension is installed, declare it in the `require` block of your project's `composer.json`:

```json
"require": {
    "ext-zip": "*",
    "ext-gd": "*"
}
```

To identify which extensions your project needs, run:

```
ddev composer check-platform-reqs
```

For extensions that cannot be declared in `composer.json` (e.g. proprietary agents such as New Relic or Tideways), set the `DRAINPIPE_PHP_EXTENSIONS` Bitbucket repository variable to a space-separated list of extension names:

```
newrelic tideways_xhprof
```

### Acquia Deploy

Acquia Deploy triggers a deployment to the Acquia `dev` environment whenever a PR is merged to `main`, equivalent to the GitHub Actions `AcquiaDeploy` workflow.

To enable Acquia Deploy on Bitbucket:

- Add the following to `composer.json`:
  ```json
  "extra": {
      "drainpipe": {
          "bitbucket": ["AcquiaDeploy"],
          "acquia": { "settings": true }
      }
  }
  ```
  If your main branch is named `master` (or anything other than `main`), set `bitbucketDeployBranch`:
  ```json
  "extra": {
      "drainpipe": {
          "bitbucket": ["AcquiaDeploy"],
          "bitbucketDeployBranch": "master",
          "acquia": { "settings": true }
      }
  }
  ```
  If you are using both Acquia Review Apps and Acquia Deploy, list them together:
  ```json
  "bitbucket": ["AcquiaReviewApps", "AcquiaDeploy"]
  ```
- Run `composer install` to scaffold the following files into your project:
  - `bitbucket-pipelines.yml` — generated at the repository root and kept up to date on every `composer install`. Do not edit this file manually — changes will be overwritten.
  - `Taskfile.yml` — a `bitbucket` include pointing to `vendor/lullabot/drainpipe/tasks/bitbucket.yml` is auto-injected

**How it works**

When a PR is merged to `main` the `branches.main` pipeline:

1. Installs system dependencies and configures SSH
2. Runs `composer install`
3. Installs Acquia CLI and authenticates (`task bitbucket:acquia:setup`)
4. Runs the pre-deploy build hook if defined (`task bitbucket:acquia:build` → `task acquia:deploy:before`)
5. Resolves the VCS branch and remote that the Acquia `dev` environment tracks, pushes code via `task deploy:git`, and waits for the code switch to complete (`task bitbucket:acquia:push-dev`)
6. Downloads Drush aliases, runs `task acquia:deploy:after` (if defined), then `task update` or `task drupal:update`, clears caches on all domains, and posts a commit status (`task bitbucket:acquia:update-dev`)

**User-defined hooks**

Add these tasks to your project's `Taskfile.yml` as needed:

```yaml
tasks:
  acquia:deploy:before:
    desc: "Runs before the Acquia deploy snapshot — compile assets, etc. Do NOT call drupal:composer:production here."
    cmds:
      - task: build

  acquia:deploy:after:
    desc: "Runs after code is switched on Acquia — typically calls 'task drupal:update'"
    cmds:
      - task: drupal:update
        vars:
          site: "{{.site}}"
```

**Bitbucket repository variables**

Add these in your Bitbucket repository settings under **Repository variables**:

| Variable | Secured | Description |
|---|---|---|
| `ACQUIA_API_KEY` | Yes | Acquia API Key |
| `ACQUIA_API_SECRET` | Yes | Acquia API Secret |
| `ACQUIA_SSH_PRIVATE_KEY` | Yes | SSH private key (base64-encoded) with Acquia Git access |
| `ACQUIA_SITE_GROUP` | No | Application/site group name (e.g. `mysite` from `mysite.dev`) |
| `BITBUCKET_USERNAME` | No | Bitbucket username — required for commit status API calls |
| `BITBUCKET_APP_PASSWORD` | Yes | Bitbucket App Password with `pullrequest:read` scope — required for commit status |
| `DRAINPIPE_PHP_EXTENSIONS` | No | Space-separated list of additional PHP extensions to install beyond those declared in `composer.json` (see [PHP extensions](#php-extensions)) |

> Note: `BITBUCKET_COMMIT` is injected automatically by Bitbucket Pipelines and does not need to be set manually.

> Note: When both `AcquiaReviewApps` and `AcquiaDeploy` are configured, `composer install` generates a single merged `bitbucket-pipelines.yml` containing all pipeline sections. Do not edit this file manually — changes will be overwritten on the next `composer install`.

### Acquia Review Apps

Acquia Review Apps create an [Acquia Cloud Development Environment (CDE)](https://docs.acquia.com/acquia-cloud-platform/manage-apps/dev-env/) for every pull request, equivalent to Pantheon Multidev environments.

To enable Acquia Review Apps on Bitbucket:

- Add the following to `composer.json`:
  ```json
  "extra": {
      "drainpipe": {
          "bitbucket": ["AcquiaReviewApps"],
          "acquia": { "settings": true }
      }
  }
  ```
- Run `composer install` to scaffold the following files into your project:
  - `bitbucket-pipelines.yml` — generated at the repository root and kept up to date on every `composer install`. Do not edit this file manually — changes will be overwritten.
  - `Taskfile.yml` — a `bitbucket` include pointing to `vendor/lullabot/drainpipe/tasks/bitbucket.yml` is auto-injected

**How it works**

When a pull request is opened or updated, the `pull-requests` pipeline:

1. Installs system dependencies and configures SSH
2. Runs `composer install`
3. Installs Acquia CLI and authenticates (`task bitbucket:acquia:setup`)
4. Runs the pre-deploy build hook if defined (`task bitbucket:acquia:build` → `task acquia:deploy:before`)
5. Pushes code to a PR-specific branch on Acquia, creates the CDE (`PR-{N}`) if it doesn't exist, copies the database from the source environment (default: `dev`) unless `ACQUIA_REVIEW_RUN_INSTALLER` is set, and waits for the code switch to complete (`task bitbucket:acquia:push-cde`)
6. Downloads Drush aliases, runs `task acquia:deploy:after` (if defined) and `task update` or `task drupal:update`, then posts the environment URL as a commit status (`task bitbucket:acquia:update-cde`)

Stale CDEs are **not** deleted automatically on PR close. See [Scheduling the cleanup pipeline](#scheduling-the-cleanup-pipeline) below.

**Bitbucket repository variables**

Add these in your Bitbucket repository settings under **Repository variables**:

| Variable | Secured | Description |
|---|---|---|
| `ACQUIA_API_KEY` | Yes | Acquia API Key |
| `ACQUIA_API_SECRET` | Yes | Acquia API Secret |
| `ACQUIA_SSH_PRIVATE_KEY` | Yes | SSH private key (base64-encoded) with Acquia Git access |
| `ACQUIA_APP_UUID` | No | Application UUID from the Acquia Cloud console |
| `ACQUIA_SITE_GROUP` | No | Application/site group name (e.g. `mysite` from `mysite.dev`) |
| `BITBUCKET_USERNAME` | No | Bitbucket username — required for commit status and cleanup API calls |
| `BITBUCKET_APP_PASSWORD` | Yes | Bitbucket App Password with `pullrequest:read` scope — required for commit status and cleanup |
| `ACQUIA_SOURCE_ENVIRONMENT` | No | Environment to copy the database from (default: `dev`) |
| `ACQUIA_REVIEW_RUN_INSTALLER` | No | Set to `"true"` to run `drush site:install --existing-config` instead of copying the database |
| `DRAINPIPE_PHP_EXTENSIONS` | No | Space-separated list of additional PHP extensions to install beyond those declared in `composer.json` (see [PHP extensions](#php-extensions)) |

> Note: `BITBUCKET_WORKSPACE`, `BITBUCKET_REPO_SLUG`, `BITBUCKET_COMMIT`, and `BITBUCKET_PR_ID` are injected automatically by Bitbucket Pipelines and do not need to be set manually.

**Scheduling the cleanup pipeline**

Bitbucket does not trigger pipelines on PR close. To avoid accumulating stale CDEs, schedule the `acquia-review-apps-cleanup` custom pipeline:

1. In your Bitbucket repository, go to **Repository settings → Pipelines → Schedules**
2. Add a new schedule for the `acquia-review-apps-cleanup` custom pipeline (e.g., daily at midnight)

**Known limitations**

- No automatic cancel-in-progress — multiple commits to the same PR will queue rather than cancel prior runs.
- Extra credentials required — `BITBUCKET_USERNAME` and `BITBUCKET_APP_PASSWORD` must be set manually, unlike GitHub where `GITHUB_TOKEN` is injected automatically.

### Async deploy with Quicksilver (GitLab)

The `AsyncDeploy` option is also available for GitLab. Add it alongside `"ReviewApps"`:

```json
"extra": {
    "drainpipe": {
        "gitlab": {
            "pantheon": ["Deploy", "ReviewApps", "AsyncDeploy"]
        }
    }
}
```

Then run `composer install`. The following files are scaffolded or replaced:

- `.drainpipe/gitlab/PantheonReviewApps.gitlab-ci.yml` — replaced with the async variant (exits after git push)
- `.drainpipe/gitlab/PantheonReviewAppsPostDeploy.gitlab-ci.yml` — new post-deploy job triggered by Quicksilver
- `web/private/scripts/drainpipe_notify_gitlab.php` — Quicksilver script that fires the pipeline trigger

#### Manual step: add the Quicksilver hook to `pantheon.yml`

Drainpipe does not auto-edit `pantheon.yml` because it is version-controlled and site-specific.
Add the following to your site's `pantheon.yml`:

```yaml
workflows:
  sync_code:
    after:
      - type: webphp
        description: Notify CI after Pantheon code sync
        script: private/scripts/drainpipe_notify_gitlab.php
```

> **Important:** the path is `private/scripts/` — **not** `web/private/scripts/`. Pantheon resolves
> this path relative to the web root when `web_docroot: true` is set. Using the `web/` prefix is a
> common misconfiguration that silently prevents the hook from running.

#### Set Pantheon secrets (once per site)

```bash
terminus secret:set <site> drainpipe_gitlab_url           https://gitlab.com
terminus secret:set <site> drainpipe_gitlab_project_id    <numeric-project-id>
terminus secret:set <site> drainpipe_gitlab_trigger_token <pipeline-trigger-token>
terminus secret:set <site> drainpipe_gitlab_ref           main
```

> **Note:** Job 2 (post-deploy) is triggered via a pipeline trigger and runs on the `main` branch,
> not the MR branch. This is intentional — Job 2 only needs `composer install` to obtain the
> `drush`/`task` binaries; it does not rebuild the project. Do not expect Job 2 to run on the MR
> branch.

> **Note:** `terminus secret:set` requires the
> [`terminus-secrets-manager-plugin`](https://github.com/pantheon-systems/terminus-secrets-manager-plugin).
> Add it to the `TERMINUS_PLUGINS` CI variable to make it available in CI.

### Multidev content cloning performance

By default, every push to an open pull request / merge request wipes the multidev's database and
files and re-clones them from the source environment (e.g. `live`). This guarantees that reviewers
always see content that mirrors production, but it is the slowest part of the deployment: cloning a
large database can add several minutes to every CI run.

Set `PANTHEON_SKIP_WIPE_MULTIDEV` to `'true'` (GitHub) or `"true"` (GitLab) to change this
behaviour:

- **First push** (multidev does not exist yet): content is still cloned from the source environment
  so the environment starts with realistic data.
- **Subsequent pushes** (multidev already exists): the wipe step is skipped. Only code is updated.
  The database and files remain as they were after the previous deployment, which may include data
  entered or modified by reviewers.

**When to use it:** `PANTHEON_SKIP_WIPE_MULTIDEV=true` is a good default for projects where
reviewers do not depend on a fresh production database for each review, or where the `live`
database is large enough to make cloning noticeably slow. Keep it at the default `false` when it
is important that each push reflects the current production content (e.g. for content-heavy sites
where QA involves checking migrations or editor workflows).

## Tugboat

Add the following to `composer.json` to add Tugboat configuration:

```json
{
    "extra": {
        "drainpipe": {
            "tugboat": {}
        }
    }
}
```

Then, run `ddev composer install` to generate:
- `.tugboat/config.yml` - Complete Tugboat configuration
- `.tugboat/scripts/` - Helper scripts (if needed)
- `web/sites/default/settings.tugboat.php` - Drupal settings for Tugboat

The following will be autodetected based on your `.ddev/config.yml`:
- Web server (nginx or apache)
- PHP version
- Database type and version
- Nodejs version
- Redis (Obtained with `ddev get ddev/ddev-redis`)
- Solr (Obtained with `ddev get ddev/ddev-solr`)

Additionally, Pantheon integration can be added:
```json
{
    "extra": {
        "drainpipe": {
            "tugboat": {
                "pantheon": true
            }
        }
    }
}
```

This will install [Terminus](https://docs.pantheon.io/terminus) in the Tugboat environment. Add `TERMINUS_MACHINE_TOKEN` as a [Tugboat environment variable](https://docs.tugboatqa.com/setting-up-tugboat/select-repo-settings/#set-environment-variables) and set `PANTHEON_SITE_ID` in your `Taskfile.yml` vars. Then add a `sync:tugboat` task to fetch the database during Tugboat preview builds:

```
  sync:tugboat:
    desc: "Fetches a database from Pantheon and imports it in Tugboat"
    vars:
      DB_DIR: /var/lib/tugboat/files/db
    cmds:
      - task: pantheon:fetch-db
      - task: drupal:import-db
```

Similarly, Acquia integration can be added:
```json
{
    "extra": {
        "drainpipe": {
            "tugboat": {
                "acquia": true
            }
        }
    }
}
```

This will install [Acquia CLI (acli)](https://docs.acquia.com/acquia-cloud-platform/add-ons/acquia-cli/start) in the Tugboat environment. Add `ACQUIA_API_KEY` and `ACQUIA_API_SECRET` as [Tugboat environment variables](https://docs.tugboatqa.com/setting-up-tugboat/select-repo-settings/#set-environment-variables) and set `ACQUIA_ENVIRONMENT_ID` in your `Taskfile.yml` vars. Then add a `sync:tugboat` task:

```
  sync:tugboat:
    desc: "Fetches a database from Acquia and imports it in Tugboat"
    vars:
      DB_DIR: /var/lib/tugboat/files/db
    cmds:
      - task: acquia:fetch-db
      - task: drupal:import-db
```

When using MySQL as the database engine in DDEV, Tugboat can be configured to
use the `percona` Docker image instead of `mysql`:
```json
{
    "extra": {
        "drainpipe": {
            "tugboat": {
                "percona": true
            }
        }
    }
}
```

### Custom Templates

For the main `php` service, you can override any build phase template by copying
it to `.tugboat/drainpipe-templates/`. Example:

```
mkdir -p .tugboat/drainpipe-templates
cp vendor/lullabot/drainpipe/scaffold/tugboat/templates/php-init.yml.twig \
   .tugboat/drainpipe-templates/
```

Edit `.tugboat/drainpipe-templates/php-init.yml.twig` to add, remove, or modify
commands, then regenerate the Tugboat configuration file with `ddev composer install`.

Available Templates:

- `php-init.yml.twig` - Init phase commands
- `php-update.yml.twig` - Update phase commands
- `php-build.yml.twig` - Build phase commands
- `php-online.yml.twig` - Online phase commands
- `config.yml.twig` - Complete Tugboat configuration (advanced)

### Tasks

Tugboat specific tasks are contained in [`tasks/tugboat.yml`](tasks/tugboat.yml).
Add the following to your `Taskfile.yml`'s `includes` section to use them:
```yml
includes:
  tugboat:
    taskfile: ./vendor/lullabot/drainpipe/tasks/tugboat.yml
    optional: true
```
| Task | Action | Usage |
|---|---|---|
| `task tugboat:drush-uli-ready` | Configures Drush with the Tugboat service URL for the environment. | Run it once as part of your Tugboat _build_ or _online_ commands defined at `.tugboat/config.yml`


It is assumed the following tasks exist:
- `sync`
- `build`
- `update`
- `online`

The `build`, `sync`, and `update` tasks can be overridden with `sync:tugboat`,
`build:tugboat`, and `update:tugboat` tasks if required (you will need to re-run
`composer install` to regenerate the Tugboat scripts if you  are adding this
task to your `Taskfile.yml` for the first time).

```
  sync:
    desc: "Fetches a database from Pantheon and imports it"
    cmds:
      - task: pantheon:fetch-db
      - task: drupal:import-db
  sync:tugboat:
    desc: "Fetches a database from Pantheon and imports it in Tugboat"
    cmds:
      - task: pantheon:fetch-db
        vars:
          DB_DIR: /var/lib/tugboat/files/db
      - task: drupal:import-db
        vars:
          DB_DIR: /var/lib/tugboat/files/db
```

>>>
💡
`composer install` should be re-run if any changes are made to the DDEV
configuration.
>>>

#### Custom init commands

You can hook into the `init` step of any service by adding them to your
`Taskfile.yml`. These additional commands will be run at the end of the
init phase for the specific Tugboat service.

Supported services:

- Webserver: `tugboat:php:init`
- Database: `tugboat:mysql:init` / `tugboat:mariadb:init` / `tugboat:postgres:init`
- Memory cache: `tugboat:redis:init` / `tugboat:memcached:init`

Example:

```
tugboat:php:init:
  cmds:
    - apt-get install -y libldap2-dev
    - docker-php-ext-install ldap
```

#### Custom online commands

You can also add an `online` step to the `php` service by adding a task
named `online:tugboat` and re-running `composer install`.

### Additional Tugboat keys

Drainpipe will fully manage your `.tugboat/config.yml` file, you should not edit
it. The following keys can be added to your `config.yml` via a
`.tugboat/config.drainpipe-override.yml` file:
```
php:
  aliases:
  urls:
  screenshot:
  visualdiff:
solr:
  commands:
  checkout:
  depends:
  volumes:
  environment:
  aliases:
  urls:
```

### Mail Configuration

By default, Drainpipe configures Tugboat environments to capture email using Tugboat's built-in mail capture service. This automatically configures:
- The core mail system to use `php_mail`
- The Mail System module (if installed) to use `php_mail` as the sender
- Symfony Mailer (if installed) to send mail through Tugboat's SMTP service

If you need to use a different mail configuration (e.g., for testing with a specific mail service or module), you can override these settings in your custom settings file (typically `web/sites/default/settings.tugboat.php` or `web/sites/default/settings.php`).

For example, to use a different mail backend:

```php
// Override the default Drainpipe mail configuration.
// This should come after including settings.tugboat.php
if (getenv('TUGBOAT_REPO')) {
  // Example: Use a custom mail transport
  $config['system.mail']['interface']['default'] = 'my_custom_mailer';

  // Example: Configure Symfony Mailer differently
  $config['symfony_mailer.settings']['default_transport'] = 'custom_transport';
  $config['symfony_mailer.mailer_transport.custom_transport']['plugin'] = 'smtp';
  $config['symfony_mailer.mailer_transport.custom_transport']['configuration']['host'] = 'custom.smtp.example.com';
  $config['symfony_mailer.mailer_transport.custom_transport']['configuration']['port'] = '587';
}
```

## Contributor Docs

This repo is public.

Please be careful to remove sensitive customer specifics when posting Issues or comments.

First time contributors need a maintainers approval for automated tests to run.
(This is so we aren't at risk of getting a big CI bill accidentally, or maliciously.)

Peer Reviewing by looking at PR code changes is nice.

Testing PR code changes on real sites is extra beneficial.

### Local Development

To test local changes, see [Testing local changes](./docs/test-script.md).

### Peer Review Guidelines for Automated Updates

These are guidelines for conducting peer reviews on automated dependency update pull requests created by Renovate.

All automated updates submitted by Renovate undergo a series of automated tests via GitHub Actions. These tests are designed to ensure compatibility and stability with the new versions of dependencies.

All Renovate peer reviews regardless if they're a minor or patch release require:
1. Reading the change logs carefully to understand the new features and fixes.
   - Assess if the changes necessitate additional test coverage or could potentially impact existing functionality.
   - Consider the implications of new features on the project's future development and maintenance.
2. All tests and checks must pass

#### Handling Version Ranges

Some dependencies allow multiple versions, like `"drush/drush": "^10|^11|^12"`.
- Renovate will create pull requests when any of these versions get patch or minor releases.
- We **DO NOT** want to merge these, because it would pin these packages to a specific version.
- We **DO** want to allow these pull requests to run checks. This will confirm that the latest version within the range Drainpipe supports is unlikely break builds.
- After all GitHub Action checks pass, leave a comment on the pull request stating such, close the pull request, and delete the branch.

#### Handling Test Failures

Occasionally, tests may fail due to transient issues or flakiness in the test suite. In such cases:

1. Verify the nature of the test failure to ensure it's not related to the dependency update.
2. If the failure seems unrelated to the update, re-run the GitHub Actions job to confirm if the issue persists.
3. Document any recurring flakiness or issues on the pull request then create a new issue linked to the pull request for further investigation.

### Conducting the Peer Review

1. **Review the Automated Update Pull Request (PR)**:
   - Ensure the PR title and description clearly describe the update and its scope.
   - Check the list of changed files to understand the extent of the update.

2. **Assess Test Results**:
   - Ensure all GitHub Actions tests have passed. Pay close attention to tests that touch on updated dependencies.
   - For failed tests, follow the "Handling Test Failures" guidelines above.

3. **Read the Dependency Change Logs**:
   - For minor point releases, review the dependency's change logs to identify any significant changes or additions.
   - Evaluate how these changes might affect the Drainpipe project.

5. **Final Decision**:
   - For patch releases with all tests passing, proceed to merge the update.
   - For minor point releases, after thorough review and consideration, decide whether to merge the update or request manual testing before merging.

### Releases

#### drainpipe and drainpipe-dev release process

When making a release, increase the version based on https://semver.org/

> MAJOR version when you make incompatible API changes
> MINOR version when you add functionality in a backward compatible manner
> PATCH version when you make backward compatible bug fixes

Specifically for drainpipe, when a new "check" is added, that might break builds in projects,
that would usually be a MINOR release, with a release note about the change.

Before making a new release, post in the lullabot internal #devops slack channel to coordinate with other maintainers.

1. Generate a GitHub release for drainpipe
  1. Supply the correct tag based on the changes and semantic versioning standards.
  2. Use the _Generate release notes_ button and review the changes to confirm the new version is correct based on semantic versioning.
  3. Set this release as latest and publish.
2. The release when published will automatically kick off a release of [drainpipe-dev](https://github.com/Lullabot/drainpipe) using the [DrainpipeDev GitHub workflow](https://github.com/Lullabot/drainpipe/actions/workflows/DrainpipeDev.ym).
3. Visit the [project board](https://github.com/orgs/Lullabot/projects/12/views/1) and archive the _Ready to Release_ column.

#### NPM package release process

To generate new NPM package releases:

1. Have the latest main branch checked out locally
2. Run `yarn install && yarn lerna publish`
3. Create a pull request with the changes
4. Once merged, locally switch to the main branch and run `yarn lerna exec -- npm publish`
