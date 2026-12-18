<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Autoloader;
use App\Core\Database\Attributes\Entity;

$baseDir = dirname(__DIR__);
require_once $baseDir . '/app/Core/Autoloader.php';
Autoloader::register($baseDir);

$args = array_slice($argv ?? [], 1);
$fresh = in_array('--fresh', $args, true);
$dropOnly = in_array('--drop', $args, true);

$app = new Application($baseDir);
$em = $app->entityManager();

$entitiesDir = $baseDir . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Entities';
$entityClasses = [];

if (is_dir($entitiesDir)) {
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($entitiesDir));
    foreach ($iterator as $file) {
        if (!$file->isFile() || $file->getExtension() !== 'php') {
            continue;
        }

        $relative = substr($file->getPathname(), strlen($entitiesDir) + 1);
        $className = 'App\\Entities\\' . str_replace(
            [DIRECTORY_SEPARATOR, '.php'],
            ['\\', ''],
            $relative
        );

        if (class_exists($className)) {
            $ref = new ReflectionClass($className);
            if ($ref->getAttributes(Entity::class) !== []) {
                $entityClasses[] = $className;
            }
        }
    }
}

if ($entityClasses === []) {
    echo "No #[Entity] classes found in app/Entities/.\n";
    exit(0);
}

foreach ($entityClasses as $entityClass) {
    $meta = $em->metadata($entityClass);
    $connName = $em->connectionForEntity($entityClass)->name();

    if ($dropOnly) {
        $em->dropSchema($entityClass);
        echo "[DROPPED] {$entityClass} -> table '{$meta->qualifiedTableName()}' on connection '{$connName}'\n";
        continue;
    }

    if ($fresh) {
        $em->dropSchema($entityClass);
    }

    $em->syncSchema($entityClass);
    echo "[SYNCED]  {$entityClass} -> table '{$meta->qualifiedTableName()}' on connection '{$connName}'\n";
}
