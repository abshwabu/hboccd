<?php

/** @var array{enabled: list<string>} $moduleConfig */
$moduleConfig = require __DIR__.'/../../config/modules.php';
$modules = $moduleConfig['enabled'];

foreach ($modules as $module) {
    $forbiddenNamespaces = [];

    foreach ($modules as $otherModule) {
        if ($otherModule === $module) {
            continue;
        }

        $forbiddenNamespaces[] = "App\\Modules\\{$otherModule}\\Models";
        $forbiddenNamespaces[] = "App\\Modules\\{$otherModule}\\Services";
    }

    arch("module {$module} does not import other modules' Models or Services")
        ->expect("App\\Modules\\{$module}")
        ->not->toUse($forbiddenNamespaces);
}
