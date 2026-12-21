# Changelog

## [6.6.0](https://github.com/Lullabot/drainpipe/compare/v6.5.1...v6.6.0) (2026-12-21)


### Features

* **lockfile-diff:** support lockfiles outside the project root ([#1411](https://github.com/Lullabot/drainpipe/issues/1411)) ([5eebc54](https://github.com/Lullabot/drainpipe/commit/5eebc54179921fbc599082da96ccfa56717c7094))


### Bug Fixes

* **acquia-deploy:** correct deployment SHA, permissions, and code-switch wait ([#1429](https://github.com/Lullabot/drainpipe/issues/1429)) ([ad21512](https://github.com/Lullabot/drainpipe/commit/ad21512a9c48b9590f14a68505deafbb164f219c))
* **ci:** fix PHPUnit on Drupal 11.5 and pin CI jobs to Drupal 10/11 ([#1433](https://github.com/Lullabot/drainpipe/issues/1433)) ([d80fd95](https://github.com/Lullabot/drainpipe/commit/d80fd95ada974330cee9e397792b2aab97f8ae66))
* **deps:** update dependency cssnano to v10 ([#1410](https://github.com/Lullabot/drainpipe/issues/1410)) ([f6f0b75](https://github.com/Lullabot/drainpipe/commit/f6f0b754467944e1b882bef78097bde1e8464588))
* **deps:** update dependency sass to v2 ([#1431](https://github.com/Lullabot/drainpipe/issues/1431)) ([f021ba7](https://github.com/Lullabot/drainpipe/commit/f021ba7ad2232fd4da2c411e913017f804169559))

## [6.5.1](https://github.com/Lullabot/drainpipe/compare/v6.5.0...v6.5.1) (2026-11-30)


### Bug Fixes

* **security:** consolidate Security and Composer-Audit jobs to reduce duplication ([#1378](https://github.com/Lullabot/drainpipe/issues/1378)) ([8690c78](https://github.com/Lullabot/drainpipe/commit/8690c780d0559058ca3c414cfae634fea7aea095))

## [6.5.0](https://github.com/Lullabot/drainpipe/compare/v6.4.1...v6.5.0) (2026-11-30)


### Features

* **security:** block web access to install.php and update.php ([#1399](https://github.com/Lullabot/drainpipe/issues/1399)) ([7c22bec](https://github.com/Lullabot/drainpipe/commit/7c22bec5d1d0f52a298fa09dea6007bb4391fcad))


### Bug Fixes

* **ddev:** pass ddev task arguments unchanged with ExecRaw ([#1405](https://github.com/Lullabot/drainpipe/issues/1405)) ([a8dd07f](https://github.com/Lullabot/drainpipe/commit/a8dd07fcb2f14c84562b7c1231243600a62de825))
* **test:** run front-end linters as binaries and support FRONTEND_DIRS ([#1374](https://github.com/Lullabot/drainpipe/issues/1374)) ([b5d0293](https://github.com/Lullabot/drainpipe/commit/b5d0293b5eea465aab8505f4ad1e9b5673410727))

## [6.4.1](https://github.com/Lullabot/drainpipe/compare/v6.4.0...v6.4.1) (2026-11-26)


### Bug Fixes

* **snapshot:** reduce disk usage when staging snapshots ([#1373](https://github.com/Lullabot/drainpipe/issues/1373)) ([9853811](https://github.com/Lullabot/drainpipe/commit/98538115ebe3269906740e6fcf51affcef838b10))

## [6.4.0](https://github.com/Lullabot/drainpipe/compare/v6.3.1...v6.4.0) (2026-11-26)


### Features

* **sass:** add support for Single Directory Components and enhance compilation process ([#1381](https://github.com/Lullabot/drainpipe/issues/1381)) ([db9a9f2](https://github.com/Lullabot/drainpipe/commit/db9a9f23f732638bf217dd47c6ef02790ef774ee))


### Bug Fixes

* **security:** pin and verify checksums for Terminus, Acquia CLI and yq downloads ([#1384](https://github.com/Lullabot/drainpipe/issues/1384)) ([2d58944](https://github.com/Lullabot/drainpipe/commit/2d589440271e4aba8cf8b2619386f899bdbe8a40))
* **vendor:** make vendor includes in Taskfile optional for better flexibility ([#1387](https://github.com/Lullabot/drainpipe/issues/1387)) ([5009346](https://github.com/Lullabot/drainpipe/commit/50093465297170f39f9d6118c5e4a0759cec5cfb))

## [6.3.1](https://github.com/Lullabot/drainpipe/compare/v6.3.0...v6.3.1) (2026-11-16)


### Bug Fixes

* **ci:** drop issues permission from the release-please app token ([#1379](https://github.com/Lullabot/drainpipe/issues/1379)) ([f456602](https://github.com/Lullabot/drainpipe/commit/f4566026b067e782075627b462e022cbb175c593))
* **ci:** make CI checks fail when they should and run WebDriver tests ([#1375](https://github.com/Lullabot/drainpipe/issues/1375)) ([64fac1b](https://github.com/Lullabot/drainpipe/commit/64fac1bb0635b372c072869f79b9d5feba76eece))
* pin Robo 5.1 in CI tests and update Pantheon and PHPUnit scaffolds ([#1382](https://github.com/Lullabot/drainpipe/issues/1382)) ([eb04491](https://github.com/Lullabot/drainpipe/commit/eb044910eed05095317ea09ba6505b74b01f52ac))
* **tests:** explain why Drupal 10 WebDriver tests are skipped ([#1377](https://github.com/Lullabot/drainpipe/issues/1377)) ([467ea6a](https://github.com/Lullabot/drainpipe/commit/467ea6a5e8c4839a83d8bfe211f997700f8d9e83))

## [6.3.0](https://github.com/Lullabot/drainpipe/compare/v6.2.1...v6.3.0) (2026-11-10)


### Features

* enhance Tugboat configuration and testing with web root support ([#1344](https://github.com/Lullabot/drainpipe/issues/1344)) ([bb6629d](https://github.com/Lullabot/drainpipe/commit/bb6629d85ff3c2ed079a925fb9d14933cb02b5fa))
* **security:** add opt-in npm audit to the GitHub Security workflow ([#1346](https://github.com/Lullabot/drainpipe/issues/1346)) ([701943c](https://github.com/Lullabot/drainpipe/commit/701943c4bb51d3ca5984756f534515ded9d0e446))


### Bug Fixes

* bump Terminus to 4.3.4 for PHP 8.5 and fix Renovate file patterns ([#1349](https://github.com/Lullabot/drainpipe/issues/1349)) ([4ed029e](https://github.com/Lullabot/drainpipe/commit/4ed029ee7a2902938e2c303c1d8b42d141dd0662))
* **deps:** update dependency chokidar to v6 ([#1336](https://github.com/Lullabot/drainpipe/issues/1336)) ([aa1e025](https://github.com/Lullabot/drainpipe/commit/aa1e0258a46c976806053175a8e176d435d35c53))
* **tests:** skip untracked check in git worktrees with a warning ([#1345](https://github.com/Lullabot/drainpipe/issues/1345)) ([d89e963](https://github.com/Lullabot/drainpipe/commit/d89e9634d1482c53ae383e421fc188817a94226e))
* **tests:** update MINK_DRIVER_ARGS_WEBDRIVER for improved browser compatibility ([#1343](https://github.com/Lullabot/drainpipe/issues/1343)) ([1706633](https://github.com/Lullabot/drainpipe/commit/1706633aab2b389fe11efef74f1dda4156a72208))

## [6.2.1](https://github.com/Lullabot/drainpipe/compare/v6.2.0...v6.2.1) (2026-09-17)


### Bug Fixes

* run pantheon:drupal-update through drainpipe_exec. ([#1316](https://github.com/Lullabot/drainpipe/issues/1316)) ([cd2bccb](https://github.com/Lullabot/drainpipe/commit/cd2bccb3608b3ecb2b60c6e9618e8be6324d21d5))

## [6.2.0](https://github.com/Lullabot/drainpipe/compare/v6.1.2...v6.2.0) (2026-09-14)


### Features

* [#553](https://github.com/Lullabot/drainpipe/issues/553) add AsyncDeploy option for Pantheon review apps via Quicksilver webhook ([#1211](https://github.com/Lullabot/drainpipe/issues/1211)) ([3f2f46b](https://github.com/Lullabot/drainpipe/commit/3f2f46bcd3ec21f97bcbb617628dd61d4c3a33bf))


### Bug Fixes

* **deps:** update dependency cssnano to v9 ([#1301](https://github.com/Lullabot/drainpipe/issues/1301)) ([e70386f](https://github.com/Lullabot/drainpipe/commit/e70386f741f1abeec9b0f2ee323496eef834f8f1))

## [6.1.2](https://github.com/Lullabot/drainpipe/compare/v6.1.1...v6.1.2) (2026-08-26)


### Bug Fixes

* [#1239](https://github.com/Lullabot/drainpipe/issues/1239) Fix phpcs comments for settings.tugboat file ([#1250](https://github.com/Lullabot/drainpipe/issues/1250)) ([07e20de](https://github.com/Lullabot/drainpipe/commit/07e20defb45fc148482a68a831065abc02be612c))
* [#1273](https://github.com/Lullabot/drainpipe/issues/1273) enable lock file maintenance for Renovate ([#1297](https://github.com/Lullabot/drainpipe/issues/1297)) ([7b5f14e](https://github.com/Lullabot/drainpipe/commit/7b5f14e26a62107304f28e6f5271c8e599c881ca))

## [6.1.1](https://github.com/Lullabot/drainpipe/compare/v6.1.0...v6.1.1) (2026-06-04)


### Bug Fixes

* [#674](https://github.com/Lullabot/drainpipe/issues/674) Add configuration to ignore files when running git status checks. ([#1079](https://github.com/Lullabot/drainpipe/issues/1079)) ([fca3606](https://github.com/Lullabot/drainpipe/commit/fca3606cd1ceeca036a45bfaedc700dce1bd2733))
* Ensure Drainpipe 6.x can be installed for Drupal 10 and 11 ([#1243](https://github.com/Lullabot/drainpipe/issues/1243)) ([1b20a1c](https://github.com/Lullabot/drainpipe/commit/1b20a1ccc1f735f12a64d9a1ab824fbda16af046))
* Reference class path with 'use'  for EnvironmentDetector ([#1229](https://github.com/Lullabot/drainpipe/issues/1229)) ([f5e2693](https://github.com/Lullabot/drainpipe/commit/f5e2693f574d38c61c69a1ffa806399d3a932819))
* **tugboat:** Update mail system overrides to support Symfony Mailer v2 ([#1239](https://github.com/Lullabot/drainpipe/issues/1239)) ([04d0a45](https://github.com/Lullabot/drainpipe/commit/04d0a45db7d260d2ba41fad43a02a2a4eeb70aa7))

## [6.1.0](https://github.com/Lullabot/drainpipe/compare/v6.0.0...v6.1.0) (2026-05-04)


### Features

* [#728](https://github.com/Lullabot/drainpipe/issues/728) Add Bitbucket Pipelines support for Acquia ([#1149](https://github.com/Lullabot/drainpipe/issues/1149)) ([db5c9c3](https://github.com/Lullabot/drainpipe/commit/db5c9c3cc536f8bab6fb6e0a9b9f11863be24f8c))


### Bug Fixes

* remove GitHub API token inputs from action.yml ([#1225](https://github.com/Lullabot/drainpipe/issues/1225)) ([b4fd162](https://github.com/Lullabot/drainpipe/commit/b4fd16268ce000c7b893cf59525372d613347d5c))

## [6.0.0](https://github.com/Lullabot/drainpipe/compare/v5.2.0...v6.0.0) (2026-04-21)


### ⚠ BREAKING CHANGES

* #1190 Drop all deprecated features for next major release ([#1215](https://github.com/Lullabot/drainpipe/issues/1215))
* #1173 Drop Nightwatch support ([#1191](https://github.com/Lullabot/drainpipe/issues/1191))

### Features

* [#1173](https://github.com/Lullabot/drainpipe/issues/1173) Drop Nightwatch support ([#1191](https://github.com/Lullabot/drainpipe/issues/1191)) ([ffc1662](https://github.com/Lullabot/drainpipe/commit/ffc16623e8b216a2a96517222fb44cd7dd09ff9b))
* [#1190](https://github.com/Lullabot/drainpipe/issues/1190) Drop all deprecated features for next major release ([#1215](https://github.com/Lullabot/drainpipe/issues/1215)) ([6d097ee](https://github.com/Lullabot/drainpipe/commit/6d097eed742958e695115d76ec89fa05a713871c))


### Bug Fixes

* [#766](https://github.com/Lullabot/drainpipe/issues/766) support ed25519 keys ([#1204](https://github.com/Lullabot/drainpipe/issues/1204)) ([b7e28e9](https://github.com/Lullabot/drainpipe/commit/b7e28e9c51af93e9b0d07fad8025cbcb3547a73a))
* improve how taskfile includes are detected in Taskfile.yml ([#1205](https://github.com/Lullabot/drainpipe/issues/1205)) ([6f9ba6b](https://github.com/Lullabot/drainpipe/commit/6f9ba6b8d23b8a9ae2883ecaabda0c03e68d0efc))
