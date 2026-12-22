<?php

declare(strict_types=1);

namespace Lullabot\Drainpipe;

use Composer\Composer;
use Composer\Config;
use Composer\EventDispatcher\EventSubscriberInterface;
use Composer\IO\IOInterface;
use Composer\Json\JsonManipulator;
use Composer\Plugin\PluginInterface;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use Composer\Util\Filesystem;
use Symfony\Component\Yaml\Yaml;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

class ScaffoldInstallerPlugin implements PluginInterface, EventSubscriberInterface
{
    /**
     * @var IOInterface
     */
    protected $io;

    /**
     * Composer instance configuration.
     *
     * @var Config
     */
    protected $config;

    /**
     * Composer extra field configuration.
     *
     * @var array
     */
    protected $extra;

    /**
     * Composer autoload-dev configuration.
     *
     * @var array
     */
    protected $autoloadDev;

    /**
     * {@inheritDoc}
     */
    public function activate(Composer $composer, IOInterface $io)
    {
        $this->io = $io;
        $this->config = $composer->getConfig();
        $this->extra = $composer->getPackage()->getExtra();
        $this->autoloadDev = $composer->getPackage()->getDevAutoload();
    }

    /**
     * {@inheritDoc}
     */
    public function deactivate(Composer $composer, IOInterface $io)
    {
    }

    /**
     * {@inheritDoc}
     */
    public function uninstall(Composer $composer, IOInterface $io)
    {
    }

    /**
     * {@inheritdoc}
     */
    public static function getSubscribedEvents()
    {
        // protectWebPaths() runs at a low priority so it edits .htaccess
        // after drupal/core-composer-scaffold has (re)written it.
        return [
            ScriptEvents::POST_INSTALL_CMD => [
                ['onPostInstallCmd', 0],
                ['protectWebPaths', -100],
            ],
            ScriptEvents::POST_UPDATE_CMD => [
                ['onPostUpdateCmd', 0],
                ['protectWebPaths', -100],
            ],
        ];
    }

    /**
     * Blocks web access to install.php and update.php on Acquia.
     *
     * Adds a managed block to the web root .htaccess file. Set
     * extra.drainpipe.protected-web-paths to false to opt out, which also
     * removes a previously added block.
     */
    public function protectWebPaths(Event $event): void
    {
        if (!$this->hasAnyAcquiaConfig()) {
            return;
        }

        $webRoot = rtrim($this->extra['drupal-scaffold']['locations']['web-root'] ?? 'web', '/');
        $htaccessPath = "./$webRoot/.htaccess";
        if (!is_file($htaccessPath)) {
            $this->io->warning("🪠 [Drainpipe] $htaccessPath not found; could not block web access to install.php and update.php.");
            return;
        }

        $contents = file_get_contents($htaccessPath);
        if ($contents === false) {
            $this->io->warning("🪠 [Drainpipe] Could not read $htaccessPath; install.php and update.php are not blocked.");
            return;
        }
        $enabled = $this->protectedWebPathsEnabled();
        $updated = $enabled
            ? ProtectedWebPaths::applyToHtaccess($contents)
            : ProtectedWebPaths::removeFromHtaccess($contents);

        if ($updated !== $contents) {
            if (file_put_contents($htaccessPath, $updated) === false) {
                $this->io->warning("🪠 [Drainpipe] Could not write $htaccessPath; install.php and update.php protection was not updated.");
                return;
            }
            $this->io->write($enabled
                ? "🪠 [Drainpipe] Blocked web access to install.php and update.php in $htaccessPath"
                : "🪠 [Drainpipe] Removed install.php and update.php protection from $htaccessPath");
        }
    }

    /**
     * Returns false if the project opted out of protected web paths.
     *
     * The opt-out is a top-level drainpipe key, not under 'acquia', because
     * extra.drainpipe.acquia enables Acquia support (and its scaffold files)
     * and the setting also silences the Pantheon warning.
     */
    private function protectedWebPathsEnabled(): bool
    {
        return ($this->extra['drainpipe']['protected-web-paths'] ?? true) !== false;
    }

    /**
     * Returns true if the project is configured for Acquia hosting.
     */
    private function hasAnyAcquiaConfig(): bool
    {
        if (isset($this->extra['drainpipe']['acquia'])) {
            return true;
        }
        if (!empty($this->extra['drainpipe']['github']['acquia'])) {
            return true;
        }
        $bitbucket = $this->extra['drainpipe']['bitbucket'] ?? [];
        if (is_array($bitbucket)) {
            foreach ($bitbucket as $pipeline) {
                if (is_string($pipeline) && str_starts_with($pipeline, 'Acquia')) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * Handle post install command events.
     *
     * @param Event $event the event to handle
     */
    public function onPostInstallCmd(Event $event)
    {
        $this->installNvmRc();
        $this->installTaskfile();
        $this->installGitignore();
        $this->installDdevCommand();
        $this->installHostingProviderSupport($event->getComposer());
        $this->installCICommands($event->getComposer());
        $this->configureRenovateIgnore();
        $this->installEnvSupport();
        if ($this->hasAnyPantheonCIConfig() || $this->hasPantheonConfigurationFiles()) {
            $this->checkPantheonSystemDrupalIntegrations($event->getComposer());
        }
    }

    /**
     * Handle post update command events.
     *
     * @param event $event The event to handle
     */
    public function onPostUpdateCmd(Event $event)
    {
        $this->installNvmRc();
        $this->installTaskfile();
        $this->installGitignore();
        $this->installDdevCommand();
        $this->installHostingProviderSupport($event->getComposer());
        $this->installCICommands($event->getComposer());
        $this->configureRenovateIgnore();
        $this->installEnvSupport();
        if ($this->hasAnyPantheonCIConfig() || $this->hasPantheonConfigurationFiles()) {
            $this->checkPantheonSystemDrupalIntegrations($event->getComposer());
        }
    }

    /**
     * Copies .nvmrc from Drainpipe root directory if it doesn't yet exist.
     */
    private function installNvmRc(): void
    {
        $vendor = $this->config->get('vendor-dir');
        $nvmrcPath = $vendor.'/lullabot/drainpipe/.nvmrc';

        if (!file_exists('./.nvmrc')) {
            $this->io->write('<info>Creating initial .nvmrc file...</info>');
            $fs = new Filesystem();
            $fs->copy(
                $nvmrcPath,
                './.nvmrc'
            );
        } else {
            $this->io->write('<info>.nvmrc file already present, skipping...</info>');
        }

    }

    /**
     * Copies Taskfile.yml from the scaffold directory if it doesn't yet exist.
     */
    private function installTaskfile(): void
    {
        $vendor = $this->config->get('vendor-dir');
        $taskfilePath = $vendor.'/lullabot/drainpipe/scaffold/Taskfile.yml';

        if (!file_exists('./Taskfile.yml')) {
            $this->io->write('<info>Creating initial Taskfile.yml...</info>');
            $fs = new Filesystem();
            $fs->copy(
                $taskfilePath,
                './Taskfile.yml'
            );
        } else {
            $scaffoldTaskFile = Yaml::parseFile($taskfilePath);
            $projectTaskfile = Yaml::parseFile('./Taskfile.yml');
            $missingIncludes = [];
            foreach ($scaffoldTaskFile['includes'] as $key => $value) {
                $scaffoldPath = is_array($value) ? ($value['taskfile'] ?? '') : $value;
                $projectValue = $projectTaskfile['includes'][$key] ?? null;
                $projectPath = is_array($projectValue) ? ($projectValue['taskfile'] ?? '') : (string) $projectValue;
                if ($scaffoldPath !== $projectPath) {
                    $missingIncludes[] = $key;
                }
            }
            if (!empty($missingIncludes)) {
                $this->io->warning(
                    'Taskfile.yml has either been customized or requires review. Currently the following includes are missing or outdated:'
                );
                foreach ($missingIncludes as $include) {
                    $value = $scaffoldTaskFile['includes'][$include];
                    $valueString = is_array($value) ? Yaml::dump($value, 0) : $value;
                    $this->io->warning(
                        sprintf(
                            '  - %s: %s',
                            $include,
                            $valueString
                        )
                    );
                }
                $this->io->warning(
                    sprintf(
                        'Compare Taskfile.yml includes in the root of your repository with %s and update as needed.',
                        $taskfilePath
                    )
                );
            }
            if (empty($projectTaskfile['tasks']['sync'])) {
                $this->io->warning(
                    'Taskfile.yml does not contain a "sync" task.'
                );
            }
            if (empty($projectTaskfile['tasks']['build'])) {
                $this->io->warning(
                    'Taskfile.yml does not contain a "build" task.'
                );
            }
            if (empty($projectTaskfile['tasks']['update'])) {
                $this->io->warning(
                    'Taskfile.yml does not contain an "update" task and will fall back to using "task drupal:update".'
                );
            }
        }
    }

    /**
     * Copies gitignore from the scaffold directory if it doesn't yet exist.
     */
    private function installGitignore(): void
    {
        $vendor = $this->config->get('vendor-dir');
        $gitignorePath = $vendor.'/lullabot/drainpipe/scaffold/gitignore';
        if (!file_exists('./.gitignore')) {
            $this->io->write('<info>Creating initial .gitignore...</info>');
            $fs = new Filesystem();
            $fs->copy("$gitignorePath/common.gitignore", './.gitignore');
            if (file_exists('./.ddev/config.yaml')) {
                $fp = fopen('./.gitignore', 'a');
                fwrite($fp, file_get_contents("$gitignorePath/ddev.gitignore"));
                fclose($fp);
            }
        } else {
            $contents = file_get_contents('./.gitignore');
            if (strpos($contents, '.task') === false) {
                $this->io->warning(
                    sprintf(
                        '.gitignore does not contain drainpipe ignores. Compare .gitignore in the root of your repository with %s and update as needed.',
                        $gitignorePath
                    )
                );
            }
        }
    }

    /**
     * Configures Renovate to ignore dependencies managed by Drainpipe.
     */
    private function configureRenovateIgnore(): void
    {
        $renovateConfigPath = './renovate.json';
        $fs = new Filesystem();

        // Create base renovate.json if it doesn't exist
        if (!file_exists($renovateConfigPath)) {
            $this->io->write('<info>Creating initial renovate.json file...</info>');
            $baseConfig = [
                '$schema' => 'https://docs.renovatebot.com/renovate-schema.json',
                'extends' => [
                    'config:recommended'
                ]
            ];
            $this->writeJsonFile($renovateConfigPath, $baseConfig);
        }

        // Read and parse the existing renovate.json
        $renovateConfigJson = file_get_contents($renovateConfigPath);
        $renovateConfig = json_decode($renovateConfigJson, true);

        if ($renovateConfig === null) {
            $this->io->warning('Unable to parse renovate.json - skipping Renovate configuration');
            return;
        }

        // Initialize packageRules if it doesn't exist
        if (!isset($renovateConfig['packageRules']) || !is_array($renovateConfig['packageRules'])) {
            $renovateConfig['packageRules'] = [];
        }

        // Check if the rule already exists
        $ruleExists = false;
        foreach ($renovateConfig['packageRules'] as $rule) {
            if (isset($rule['matchPackageNames'])
                && is_array($rule['matchPackageNames'])
                && in_array('marocchino/sticky-pull-request-comment', $rule['matchPackageNames'])
                && isset($rule['matchManagers'])
                && is_array($rule['matchManagers'])
                && in_array('github-actions', $rule['matchManagers'])
            ) {
                $ruleExists = true;
                break;
            }
        }

        // Add the rule if it doesn't exist
        if (!$ruleExists) {
            $renovateConfig['packageRules'][] = [
                'matchManagers' => ['github-actions'],
                'matchPackageNames' => ['marocchino/sticky-pull-request-comment'],
                'enabled' => false,
                'description' => 'Managed by Drainpipe',
            ];

            $this->writeJsonFile($renovateConfigPath, $renovateConfig);
            $this->io->write('<info>Updated renovate.json to ignore Drainpipe managed dependencies</info>');
        }
    }

    /**
     * Writes JSON data to a file with 2-space indentation.
     *
     * @param string $path
     *   The file path.
     * @param array $data
     *   The data to encode.
     */
    private function writeJsonFile(string $path, array $data): void
    {
        try {
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $this->io->warning(sprintf('Failed to encode JSON for file "%s": %s', $path, $e->getMessage()));
            return;
        }

        $json = preg_replace_callback('/^ +/m', function ($m) {
            return str_repeat(' ', strlen($m[0]) / 2);
        }, $json);

        if ($json === null) {
            $this->io->warning(sprintf('Failed to process JSON for file "%s" (preg_replace_callback error).', $path));
            return;
        }

        if (file_put_contents($path, $json . PHP_EOL) === false) {
            $this->io->warning(sprintf('Failed to write to file: %s', $path));
        }
    }

    /**
     * Install .env support.
     */
    private function installEnvSupport(): void
    {
        $fs = new Filesystem();
        $vendor = $this->config->get('vendor-dir');
        // Copy this over as the other files in composer drupal-scaffold
        // are added to the gitignore, and this should be checked in.
        if (!is_file('./.env.defaults')) {
            $fs->copy($vendor . '/lullabot/drainpipe/scaffold/env/env.defaults', './.env.defaults');
        }
        $vendorRelative = str_replace(getcwd() . DIRECTORY_SEPARATOR, '', $vendor);
        $dotenvFile = "$vendorRelative/lullabot/drainpipe/scaffold/env/dotenv.php";
        $files = $this->autoloadDev['files'] ?? [];

        if (!in_array($dotenvFile, $files)) {
            $files[] = $dotenvFile;
            $composerFile = $this->config->getConfigSource()->getName();
            $manipulator = new JsonManipulator(file_get_contents($composerFile));
            $manipulator->addSubNode('autoload-dev', 'files', $files);
            file_put_contents($composerFile, $manipulator->getContents());
            $this->io->write('<info>🪠 [Drainpipe] Added dotenv.php to autoload-dev files in composer.json</info>');
        }
    }

    /**
     * Installs DDEV custom task command and settings.php file.
     */
    private function installDdevCommand(): void
    {
        if (file_exists('./.ddev/config.yaml')) {
            $vendor = $this->config->get('vendor-dir');
            $ddevScaffoldDir = $vendor . '/lullabot/drainpipe/scaffold/ddev/';
            $fs = new Filesystem();
            $fs->ensureDirectoryExists('./.ddev/commands/web');
            $fs->copy($ddevScaffoldDir . 'task-command.sh', './.ddev/commands/web/task');
            $fs->ensureDirectoryExists('./.ddev/web-build');
            $fs->copy($ddevScaffoldDir . 'drainpipe.Dockerfile', './.ddev/web-build/Dockerfile.drainpipe');
            $fs->copy($vendor . '/lullabot/drainpipe/.taskfile', './.ddev/web-build/taskfile');
            if (file_exists('./web/sites/default/settings.ddev.php')) {
                $settings = file_get_contents('./web/sites/default/settings.ddev.php');
                if (str_contains($settings, 'environment_indicator.indicator')) {
                    $include = <<<'EOT'
// See https://architecture.lullabot.com/adr/20210609-environment-indicator/
$config['environment_indicator.indicator']['name'] = 'Local';
$config['environment_indicator.indicator']['bg_color'] = '#505050';
$config['environment_indicator.indicator']['fg_color'] = '#ffffff';
EOT;
                    file_put_contents('./web/sites/default/settings.ddev.php', $include . PHP_EOL, FILE_APPEND);
                }
            }

            // Configure DDEV to use NodeJS version set in .nvmrc
            $data = Yaml::parseFile('./.ddev/config.yaml', Yaml::PARSE_OBJECT_FOR_MAP);
            $data = json_decode(json_encode($data), true);
            if (!is_array($data)) {
                $data = [];
            }
            $data['nodejs_version'] = 'auto';
            file_put_contents('./.ddev/config.yaml', Yaml::dump($data, 10, 2, Yaml::DUMP_EMPTY_ARRAY_AS_SEQUENCE));
        }
    }

    /**
     * Returns true if any Pantheon CI configuration is present.
     *
     * Checks for a non-empty 'pantheon' sub-key under either
     * $this->extra['drainpipe']['github'] or
     * $this->extra['drainpipe']['gitlab'].
     *
     * @return bool
     */
    private function hasAnyPantheonCIConfig(): bool
    {
        $githubPantheon = $this->extra['drainpipe']['github']['pantheon'] ?? [];
        $gitlabPantheon = $this->extra['drainpipe']['gitlab']['pantheon'] ?? [];
        return !empty($githubPantheon) || !empty($gitlabPantheon);
    }

    /**
     * Install hosting provider support.
     *
     * @param Composer $composer The Composer instance.
     */
    private function installHostingProviderSupport(Composer $composer): void
    {
        $scaffoldPath = $this->config->get('vendor-dir') . '/lullabot/drainpipe/scaffold';

        if (isset($this->extra['drainpipe']['acquia'])) {
            $this->installAcquiaSupport($scaffoldPath);
        }

        if ($this->hasAnyPantheonCIConfig()) {
            $this->installPantheonSupport($scaffoldPath, $composer);
        }
    }

    /**
     * Install Acquia hosting provider support files.
     *
     * Copies CI-agnostic Acquia scaffold files into the project.
     *
     * @param string $scaffoldPath The path to the scaffold files to copy from.
     */
    private function installAcquiaSupport(string $scaffoldPath): void
    {
        $fs = new Filesystem();
        if (!file_exists('.drainpipeignore')) {
            $fs->copy("$scaffoldPath/acquia/.drainpipeignore", '.drainpipeignore');
        }
        if (!empty($this->extra['drainpipe']['acquia']['settings'])) {
            // settings.acquia.php
            if (!file_exists('./web/sites/default/settings.acquia.php')) {
                $fs->copy("$scaffoldPath/acquia/settings.acquia.php", './web/sites/default/settings.acquia.php');
            }
            if (file_exists('./web/sites/default/settings.php')) {
                $settings = file_get_contents('./web/sites/default/settings.php');
                if (strpos($settings, 'settings.acquia.php') === false) {
                    $include = <<<'EOT'
include __DIR__ . "/settings.acquia.php";
EOT;
                    file_put_contents('./web/sites/default/settings.php', $include . PHP_EOL, FILE_APPEND);
                }
            }
        }
    }

    /**
     * Install Pantheon hosting provider support files (CI-agnostic).
     *
     * Copies files required for Pantheon deployments regardless of which CI
     * system the project uses.
     *
     * @param string $scaffoldPath The path to the scaffold files to copy from.
     * @param Composer $composer The Composer instance.
     */
    private function installPantheonSupport(string $scaffoldPath, Composer $composer): void
    {
        $fs = new Filesystem();

        // .drainpipeignore
        if (!file_exists('.drainpipeignore')) {
            $fs->copy("$scaffoldPath/pantheon/.drainpipeignore", '.drainpipeignore');
        }
        else {
            $contents = file_get_contents('./.drainpipeignore');
            if (strpos($contents, '/web/sites/default/files') === false) {
                $this->io->warning(
                    sprintf(
                        '.gitignore does not contain drainpipe ignores. Compare .drainpipeignore in the root of your repository with %s and update as needed.',
                        "$scaffoldPath/pantheon/.drainpipeignore"
                    )
                );
            }
        }

        // pantheon.yml
        if (!file_exists('./pantheon.yml')) {
            $fs->copy("$scaffoldPath/pantheon/pantheon.yml", './pantheon.yml');
        }
        else {
            $this->warnMissingPantheonProtectedPaths();
        }
    }

    /**
     * Warns when an existing pantheon.yml doesn't protect the installer paths.
     *
     * Existing pantheon.yml files are never modified; recommend the protected
     * paths instead. Pantheon merges the upstream's protected paths with the
     * site's unless pantheon.yml sets protected_web_paths_override.
     */
    private function warnMissingPantheonProtectedPaths(): void
    {
        if (!$this->protectedWebPathsEnabled()) {
            return;
        }
        try {
            $upstream = is_file('./pantheon.upstream.yml') ? (array) Yaml::parseFile('./pantheon.upstream.yml') : [];
            $site = (array) Yaml::parseFile('./pantheon.yml');
        }
        catch (\Exception $e) {
            // Leave pantheon.yml validation to Pantheon.
            return;
        }
        $missing = ProtectedWebPaths::missingPantheonPaths($upstream, $site);
        if (empty($missing)) {
            return;
        }
        $message = "🪠 [Drainpipe] pantheon.yml does not protect these paths from web access. Add them under 'protected_web_paths': " .
            implode(', ', $missing) . '.';
        if (ProtectedWebPaths::pantheonOverridesUpstream($site)) {
            $message .= " pantheon.yml sets 'protected_web_paths_override: true', so paths from pantheon.upstream.yml are not applied.";
        }
        $message .= ' To silence this warning, set extra.drainpipe.protected-web-paths to false.';
        $this->io->warning($message);
    }

    /**
     * Install CI Commands.
     */
    private function installCICommands(Composer $composer): void
    {
        $scaffoldPath = $this->config->get('vendor-dir') . '/lullabot/drainpipe/scaffold';
        $this->installGitlabCI($scaffoldPath, $composer);
        $this->installGitHubActions($scaffoldPath, $composer);
        $this->installBitbucketPipelines($scaffoldPath);
    }

    /**
     * Install GitLab CI configuration if defined in composer.json
     *
     * @param string $scaffoldPath The path to the scaffold files to copy from.
     */
    private function installGitlabCI(string $scaffoldPath, Composer $composer): void {
        $fs = new Filesystem();
        $fs->removeDirectory('./.drainpipe/gitlab');

        if (!isset($this->extra['drainpipe']['gitlab']) || !is_array($this->extra['drainpipe']['gitlab'])) {
            return;
        }

        $fs->ensureDirectoryExists('./.drainpipe/gitlab');
        if (file_exists('./.ddev/config.yaml')) {
            $fs->ensureDirectoryExists('.gitlab/drainpipe');
            $fs->copy("$scaffoldPath/gitlab/DDEV.gitlab-ci.yml", ".gitlab/drainpipe/DDEV.gitlab-ci.yml");
            $this->io->write("🪠 [Drainpipe] .gitlab/drainpipe/DDEV.gitlab-ci.yml installed");
        }
        else {
            $fs->copy("$scaffoldPath/gitlab/Common.gitlab-ci.yml", ".drainpipe/gitlab/Common.gitlab-ci.yml");
            $this->io->write("🪠 [Drainpipe] .drainpipe/gitlab/Common.gitlab-ci.yml installed");
        }

        if (isset($this->extra['drainpipe']['testing']) && is_array($this->extra['drainpipe']['testing'])) {
            foreach ($this->extra['drainpipe']['testing'] as $framework) {
                $fs->copy("$scaffoldPath/testing/$framework.gitlab-ci.yml", ".drainpipe/gitlab/$framework.gitlab-ci.yml");
                $this->io->write("🪠 [Drainpipe] .drainpipe/gitlab/$framework.gitlab-ci.yml installed");
            }
        }

        foreach ($this->extra['drainpipe']['gitlab'] as $key => $value) {
            // Handle the pantheon provider sub-key.
            if ($key === 'pantheon' && is_array($value)) {
                $this->ensurePantheonTaskfileInclude();
                if (in_array('Deploy', $value)) {
                    $file = "gitlab/Pantheon.gitlab-ci.yml";
                    if (file_exists("$scaffoldPath/$file")) {
                        $fs->copy("$scaffoldPath/$file", ".drainpipe/$file");
                        $this->io->write("🪠 [Drainpipe] .drainpipe/$file installed");
                    }
                    else {
                        $this->io->warning("🪠 [Drainpipe] $scaffoldPath/$file does not exist");
                    }
                }
                if (in_array('ReviewApps', $value)) {
                    $file = "gitlab/PantheonReviewApps.gitlab-ci.yml";
                    if (file_exists("$scaffoldPath/$file")) {
                        $fs->copy("$scaffoldPath/$file", ".drainpipe/$file");
                        $this->io->write("🪠 [Drainpipe] .drainpipe/$file installed");
                    }
                    else {
                        $this->io->warning("🪠 [Drainpipe] $scaffoldPath/$file does not exist");
                    }
                }
                // AsyncDeploy overrides the blocking review job with an async variant.
                // Requires ReviewApps to also be set.
                if (in_array('AsyncDeploy', $value) && in_array('ReviewApps', $value)) {
                    $fs->copy("$scaffoldPath/gitlab/PantheonReviewAppsAsyncJob.gitlab-ci.yml", ".drainpipe/gitlab/PantheonReviewApps.gitlab-ci.yml");
                    $fs->copy("$scaffoldPath/gitlab/PantheonReviewAppsPostDeploy.gitlab-ci.yml", ".drainpipe/gitlab/PantheonReviewAppsPostDeploy.gitlab-ci.yml");
                    $fs->ensureDirectoryExists('./web/private/scripts');
                    $fs->copy("$scaffoldPath/pantheon/quicksilver/drainpipe_notify_gitlab.php", './web/private/scripts/drainpipe_notify_gitlab.php');
                    $this->io->write('🪠 [Drainpipe] Pantheon async deploy (GitLab) scaffolded.');
                }
                continue;
            }

            if ($value !== true) {
                continue;
            }
            $gitlab = $key;
            $file = "gitlab/$gitlab.gitlab-ci.yml";
            if (file_exists("$scaffoldPath/$file")) {
                $fs->copy("$scaffoldPath/$file", ".drainpipe/$file");
                $this->io->write("🪠 [Drainpipe] .drainpipe/$file installed");
            }
            else {
                $this->io->warning("🪠 [Drainpipe] $scaffoldPath/$file does not exist");
            }
        }

        if (!file_exists('./.gitlab-ci.yml')) {
            $fs->copy("$scaffoldPath/gitlab/gitlab-ci.example.yml", './.gitlab-ci.yml');
        }
    }

    /**
     * Check if package pantheon-systems/drupal-integrations is installed.
     * If not installed, recommend the user to install it.
     *
     * @param \Composer\Composer $composer
     *   The Composer instance.
     *
     * @return void
     *   No return value.
     */
    private function checkPantheonSystemDrupalIntegrations(Composer $composer): void {
        $repositoryManager = $composer->getRepositoryManager();
        $localRepository = $repositoryManager->getLocalRepository();
        $package = $localRepository->findPackage('pantheon-systems/drupal-integrations', '*');
        if ($package) {
            return; // Found the package, no warning needed.
        }
        $this->pantheonSystemDrupalIntegrationsWarning();
    }

    /**
     * Check for common Pantheon configuration files.
     *
     * @return bool
     *   True if the site uses Pantheon, false otherwise.
     */
    private function hasPantheonConfigurationFiles(): bool
    {
        return is_file('./pantheon.yml')
            || is_file('./pantheon.upstream.yml');
    }

    /**
     * Display a warning about the pantheon-systems/drupal-integrations package.
     */
    private function pantheonSystemDrupalIntegrationsWarning(): void {
        $this->io->warning("🪠 [Drainpipe] For Pantheon sites, we strongly recommend installing the pantheon-systems/drupal-integrations package. Essential Pantheon functionality depends on this package.");
    }

    /**
     * Install GitHub Actions configuration if defined in composer.json
     *
     * @param string $scaffoldPath The path to the scaffold files to copy from.
     * @param Composer $composer The Composer instance.
     */
    private function installGitHubActions(string $scaffoldPath, Composer $composer): void {
        $fs = new Filesystem();
        $fs->removeDirectory('./.github/actions/drainpipe');

        if (!isset($this->extra['drainpipe']['github']) || !is_array($this->extra['drainpipe']['github'])) {
            return;
        }

        // Install GitHub actions
        $fs->ensureDirectoryExists('./.github/actions');
        $fs->copy("$scaffoldPath/github/actions/common", './.github/actions/drainpipe');

        // Install base GitHub workflows
        $fs->ensureDirectoryExists('./.github/workflows');
        $fs->copy("$scaffoldPath/github/workflows/TestRenovate.yml", './.github/workflows/TestRenovate.yml');

        // Install configurable GitHub workflows — non-provider values.
        foreach ($this->extra['drainpipe']['github'] as $key => $value) {
            // A plain list such as ["TestStatic"] has numeric keys, so its
            // entries match no option below.
            if (is_int($key) && is_string($value)) {
                $this->io->warning(sprintf('🪠 [Drainpipe] extra.drainpipe.github ignores "%1$s" in a plain list. Use an object instead: {"%1$s": true}.', $value));
                continue;
            }

            // LockfileDiff also accepts a list of lockfile directories.
            if ($key === 'LockfileDiff' && is_array($value)) {
                if ($value === [] || !array_is_list($value)) {
                    $this->io->warning('🪠 [Drainpipe] extra.drainpipe.github.LockfileDiff must be true or a non-empty list of directories, e.g. [".", "web/themes/custom/mytheme"]. The LockfileDiff workflow was not installed.');
                    continue;
                }
                $fs->copy("$scaffoldPath/github/workflows/LockfileDiff.yml", './.github/workflows/LockfileDiff.yml');
                $this->validateLockfileDiffPaths($value);
                continue;
            }

            if (is_array($value) || $value !== true) {
                continue;
            }

            if ($key === 'LockfileDiff') {
                $fs->copy("$scaffoldPath/github/workflows/LockfileDiff.yml", './.github/workflows/LockfileDiff.yml');
            }
            else if ($key === 'Security') {
                $fs->copy("$scaffoldPath/github/workflows/Security.yml", './.github/workflows/Security.yml');
                if (!file_exists('./.gitleaks.toml')) {
                    $fs->copy("$scaffoldPath/gitleaks.toml", './.gitleaks.toml');
                }
                $fs->ensureDirectoryExists('./.github/scripts');
                $fs->copy("$scaffoldPath/github/scripts/npm-audit.sh", './.github/scripts/npm-audit.sh');
                $this->validateNpmAuditPaths();
            }
            else if ($key === 'TestStatic') {
                $fs->copy("$scaffoldPath/github/workflows/TestStatic.yml", './.github/workflows/TestStatic.yml');
            }
            else if ($key === 'TestFunctional') {
                $fs->copy("$scaffoldPath/github/workflows/TestFunctional.yml", './.github/workflows/TestFunctional.yml');
            }
        }

        // Handle Pantheon GitHub Actions.
        $pantheonOptions = $this->extra['drainpipe']['github']['pantheon'] ?? [];
        if (!empty($pantheonOptions)) {
            $this->ensurePantheonTaskfileInclude();
            // Actions are needed for both "Actions" and "ReviewApps".
            if (in_array('Actions', $pantheonOptions) || in_array('ReviewApps', $pantheonOptions)) {
                $fs->ensureDirectoryExists('./.github/actions/drainpipe/pantheon');
                $fs->copy("$scaffoldPath/github/actions/pantheon", './.github/actions/drainpipe/pantheon');
            }
            if (in_array('ReviewApps', $pantheonOptions)) {
                if (file_exists('./.ddev/config.yaml')) {
                    $fs->copy("$scaffoldPath/github/workflows/PantheonReviewAppsDDEV.yml", './.github/workflows/PantheonReviewApps.yml');
                }
                else {
                    $fs->copy("$scaffoldPath/github/workflows/PantheonReviewApps.yml", './.github/workflows/PantheonReviewApps.yml');
                }
            }
            // AsyncDeploy overrides the blocking review workflow with an async variant.
            // Requires ReviewApps to also be set.
            if (in_array('AsyncDeploy', $pantheonOptions) && in_array('ReviewApps', $pantheonOptions)) {
                $asyncSource = file_exists('./.ddev/config.yaml')
                    ? 'PantheonReviewAppsAsyncDDEV.yml'
                    : 'PantheonReviewAppsAsync.yml';
                $fs->copy("$scaffoldPath/github/workflows/$asyncSource", './.github/workflows/PantheonReviewApps.yml');
                $fs->copy("$scaffoldPath/github/workflows/PantheonReviewAppsPostDeploy.yml", './.github/workflows/PantheonReviewAppsPostDeploy.yml');
                $fs->ensureDirectoryExists('./web/private/scripts');
                $fs->copy("$scaffoldPath/pantheon/quicksilver/drainpipe_notify_github.php", './web/private/scripts/drainpipe_notify_github.php');
                $fs->copy("$scaffoldPath/github/workflows/PantheonReviewAppsWatchdog.yml", './.github/workflows/PantheonReviewAppsWatchdog.yml');
                $fs->ensureDirectoryExists('./.github/scripts');
                $fs->copy("$scaffoldPath/github/scripts/pantheon-watchdog.sh", './.github/scripts/pantheon-watchdog.sh');
                $this->io->write('🪠 [Drainpipe] Pantheon async deploy scaffolded.');
            }
        }

        // Handle Acquia GitHub Actions.
        $acquiaOptions = $this->extra['drainpipe']['github']['acquia'] ?? [];
        if (!empty($acquiaOptions)) {
            if (in_array('Deploy', $acquiaOptions)) {
                $fs->ensureDirectoryExists('./.github/actions/drainpipe/acquia');
                $fs->copy("$scaffoldPath/github/actions/acquia", './.github/actions/drainpipe/acquia');
                $fs->copy("$scaffoldPath/github/workflows/AcquiaDeploy.yml", './.github/workflows/AcquiaDeploy.yml');
            }
        }
    }

    /**
     * Warns about misconfigured extra.drainpipe.github.NpmAudit entries.
     *
     * The Security workflow audits each listed directory from its lock file,
     * so a missing directory or lock file means nothing gets audited.
     */
    private function validateNpmAuditPaths(): void
    {
        if (!array_key_exists('NpmAudit', $this->extra['drainpipe']['github'])) {
            return;
        }
        $paths = $this->extra['drainpipe']['github']['NpmAudit'];
        if (!is_array($paths) || !array_is_list($paths)) {
            $this->io->warning('🪠 [Drainpipe] extra.drainpipe.github.NpmAudit must be a list of package directories, e.g. ["web/themes/custom/mytheme"].');
            return;
        }
        foreach ($paths as $path) {
            if (!is_string($path) || $path === '') {
                $this->io->warning('🪠 [Drainpipe] extra.drainpipe.github.NpmAudit entries must be non-empty strings.');
                continue;
            }
            $dir = rtrim($path, '/');
            if (!file_exists("./$dir/package-lock.json") && !file_exists("./$dir/npm-shrinkwrap.json")) {
                $this->io->warning("🪠 [Drainpipe] NpmAudit: no package-lock.json found in $path; it will not be audited.");
            }
        }
    }

    /**
     * Warns about misconfigured extra.drainpipe.github.LockfileDiff entries.
     *
     * The LockfileDiff workflow comments on yarn.lock and package-lock.json
     * files in each listed directory, so a directory without either lockfile
     * never gets a comment.
     *
     * @param list<mixed> $paths The configured lockfile directories.
     */
    private function validateLockfileDiffPaths(array $paths): void
    {
        foreach ($paths as $path) {
            if (!is_string($path) || $path === '') {
                $this->io->warning('🪠 [Drainpipe] extra.drainpipe.github.LockfileDiff entries must be non-empty strings.');
                continue;
            }
            $dir = rtrim($path, '/');
            if ($dir === '') {
                $dir = '.';
            }
            if (!file_exists("./$dir/yarn.lock") && !file_exists("./$dir/package-lock.json")) {
                $this->io->warning("🪠 [Drainpipe] LockfileDiff: no yarn.lock or package-lock.json found in $path; its changes will not be commented on.");
            }
        }
    }

    /**
     * Ensures the pantheon task namespace is included in Taskfile.yml.
     *
     * Called whenever any Pantheon CI configuration is being installed so that
     * `task pantheon:*` commands in scaffolded CI files resolve correctly.
     */
    private function ensurePantheonTaskfileInclude(): void
    {
        if (!file_exists('./Taskfile.yml')) {
            return;
        }
        $taskfileContent = file_get_contents('./Taskfile.yml');
        if (str_contains($taskfileContent, 'pantheon:')) {
            return;
        }
        $updated = preg_replace(
            '/^(includes:[ \t]*\n)/m',
            "$1  pantheon:\n    taskfile: ./vendor/lullabot/drainpipe/tasks/pantheon.yml\n    optional: true\n",
            $taskfileContent
        );
        if ($updated !== null && $updated !== $taskfileContent) {
            file_put_contents('./Taskfile.yml', $updated);
            $this->io->write("🪠 [Drainpipe] Added 'pantheon' include to Taskfile.yml");
        } else {
            $this->io->warning(
                "🪠 [Drainpipe] Could not auto-inject 'pantheon' include into Taskfile.yml. " .
                "Add 'pantheon' under 'includes:' manually, with 'taskfile: ./vendor/lullabot/drainpipe/tasks/pantheon.yml' and 'optional: true'."
            );
        }
    }

    /**
     * Install Bitbucket Pipelines configuration if defined in composer.json.
     *
     * @param string $scaffoldPath The path to the scaffold files to copy from.
     */
    private function installBitbucketPipelines(string $scaffoldPath): void {
        $fs = new Filesystem();
        $fs->removeDirectory('./.drainpipe/bitbucket');

        if (!isset($this->extra['drainpipe']['bitbucket']) || !is_array($this->extra['drainpipe']['bitbucket'])) {
            return;
        }

        $requested = $this->extra['drainpipe']['bitbucket'];

        // Warn about unknown pipelines.
        $known = ['AcquiaReviewApps', 'AcquiaDeploy'];
        foreach ($requested as $pipeline) {
            if (!in_array($pipeline, $known)) {
                $this->io->warning("🪠 [Drainpipe] Unknown Bitbucket pipeline: $pipeline");
            }
        }

        // Ensure the bitbucket task namespace is included in Taskfile.yml.
        if (file_exists('./Taskfile.yml')) {
            $taskfileContent = file_get_contents('./Taskfile.yml');
            if (!str_contains($taskfileContent, 'bitbucket:')) {
                $updated = preg_replace(
                    '/^(includes:[ \t]*\n)/m',
                    "$1  bitbucket:\n    taskfile: ./vendor/lullabot/drainpipe/tasks/bitbucket.yml\n    optional: true\n",
                    $taskfileContent
                );
                if ($updated !== null && $updated !== $taskfileContent) {
                    file_put_contents('./Taskfile.yml', $updated);
                    $this->io->write("🪠 [Drainpipe] Added 'bitbucket' include to Taskfile.yml");
                } else {
                    $this->io->warning(
                        "🪠 [Drainpipe] Could not auto-inject 'bitbucket' include into Taskfile.yml. " .
                        "Add 'bitbucket' under 'includes:' manually, with 'taskfile: ./vendor/lullabot/drainpipe/tasks/bitbucket.yml' and 'optional: true'."
                    );
                }
            }
        }

        // Determine which known pipelines were requested, in a stable order.
        $active = array_values(array_intersect($known, $requested));

        if (empty($active)) {
            return;
        }

        // Parse each scaffold YAML and merge the pipelines sections into one file.
        $deployBranch = $this->extra['drainpipe']['bitbucketDeployBranch'] ?? 'main';
        $merged = null;
        foreach ($active as $pipeline) {
            if ($pipeline === 'AcquiaDeploy') {
                $raw = file_get_contents("$scaffoldPath/bitbucket/AcquiaDeploy.yml");
                $raw = preg_replace('/(^\s+)main:/m', "\$1$deployBranch:", $raw);
                $parsed = Yaml::parse($raw);
            } else {
                $parsed = Yaml::parseFile("$scaffoldPath/bitbucket/$pipeline.yml");
            }
            if ($merged === null) {
                $merged = $parsed;
            } else {
                $merged['pipelines'] = array_merge(
                    $merged['pipelines'] ?? [],
                    $parsed['pipelines'] ?? []
                );
            }
        }

        file_put_contents('./bitbucket-pipelines.yml', Yaml::dump($merged, 10, 2, Yaml::DUMP_MULTI_LINE_LITERAL_BLOCK));
        $this->io->write('🪠 [Drainpipe] bitbucket-pipelines.yml updated');

        $fs->ensureDirectoryExists('./.bitbucket');
        $fs->copy("$scaffoldPath/bitbucket/setup-php.sh", './.bitbucket/setup-php.sh');
        $this->io->write('🪠 [Drainpipe] .bitbucket/setup-php.sh updated');
    }
}
