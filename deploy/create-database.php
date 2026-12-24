<?php

// Crée la base du projet si elle n'existe pas encore.
// Elle partage le serveur PostgreSQL d'un autre projet, mais pas ses données.

$name = getenv('DB_DATABASE');

$pdo = new PDO(
    sprintf('pgsql:host=%s;port=%s;dbname=postgres', getenv('DB_HOST'), getenv('DB_PORT') ?: '5432'),
    getenv('DB_USERNAME'),
    getenv('DB_PASSWORD'),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$exists = $pdo->prepare('SELECT 1 FROM pg_database WHERE datname = ?');
$exists->execute([$name]);

if (! $exists->fetchColumn()) {
    $pdo->exec('CREATE DATABASE "'.str_replace('"', '""', $name).'"');
    echo "Base $name créée.\n";
}
