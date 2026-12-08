<?php

declare(strict_types=1);

require_once dirname(__DIR__).'/src/ComposerPatchInputs.php';

use Lullabot\Drainpipe\ComposerPatchInputs;

$projectRoot = getcwd();
if ($projectRoot === false) {
    fwrite(STDERR, "Unable to determine the working directory.\n");
    exit(1);
}

$inputs = ComposerPatchInputs::fromProject($projectRoot);
$command = $argv[1] ?? 'fingerprint';

switch ($command) {
    case 'fingerprint':
        echo $inputs->fingerprint(), "\n";
        exit(0);

    case 'strategy':
        echo $inputs->reapplyStrategy(), "\n";
        exit(0);

    case 'install-paths':
        foreach ($inputs->installedPackagePaths() as $path) {
            echo $path, "\n";
        }
        exit(0);

    default:
        fwrite(STDERR, "Unknown command: {$command}\n");
        exit(1);
}
