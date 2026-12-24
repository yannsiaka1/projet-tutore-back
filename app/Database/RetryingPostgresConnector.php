<?php

namespace App\Database;

use Illuminate\Database\Connectors\PostgresConnector;
use Illuminate\Support\Str;
use Throwable;

/**
 * Réessaie la connexion pendant le réveil de PostgreSQL.
 *
 * Sur Railway, une base mise en veille refuse les connexions pendant les
 * premières secondes. Sans attente, la première requête finirait en erreur 500.
 */
class RetryingPostgresConnector extends PostgresConnector
{
    /** Attente totale maximale : 8 s, sous le délai de 15 s du frontend. */
    private const MAX_RETRIES = 8;

    private const DELAY_MS = 1000;

    protected function createPdoConnection($dsn, $username, #[\SensitiveParameter] $password, $options)
    {
        return retry(
            self::MAX_RETRIES + 1,
            fn () => $this->openConnection($dsn, $username, $password, $options),
            self::DELAY_MS,
            fn (Throwable $e) => $this->isWakingUp($e),
        );
    }

    protected function openConnection($dsn, $username, #[\SensitiveParameter] $password, $options)
    {
        return parent::createPdoConnection($dsn, $username, $password, $options);
    }

    /** Un seul cycle d'attente : le réessai de Laravel doublerait le délai. */
    protected function tryAgainIfCausedByLostConnection(Throwable $e, $dsn, $username, #[\SensitiveParameter] $password, $options)
    {
        if ($this->isWakingUp($e)) {
            throw $e;
        }

        return parent::tryAgainIfCausedByLostConnection($e, $dsn, $username, $password, $options);
    }

    private function isWakingUp(Throwable $e): bool
    {
        return Str::contains($e->getMessage(), [
            'Connection refused',
            'the database system is starting up',
        ]);
    }
}
