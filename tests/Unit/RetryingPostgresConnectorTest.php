<?php

namespace Tests\Unit;

use App\Database\RetryingPostgresConnector;
use Illuminate\Support\Sleep;
use PDO;
use PDOException;
use Tests\TestCase;

class RetryingPostgresConnectorTest extends TestCase
{
    private const REFUSED = 'SQLSTATE[08006] [7] connection to server failed: Connection refused';

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
    }

    public function test_it_waits_until_the_database_is_awake(): void
    {
        $connector = $this->connector(failures: 3, message: self::REFUSED);

        $this->assertInstanceOf(PDO::class, $connector->createConnection('dsn', [], []));
        $this->assertSame(4, $connector->attempts);
    }

    public function test_it_gives_up_after_the_maximum_wait(): void
    {
        $connector = $this->connector(failures: 100, message: self::REFUSED);

        try {
            $connector->createConnection('dsn', [], []);
            $this->fail('Une exception était attendue.');
        } catch (PDOException) {
            $this->assertSame(9, $connector->attempts);
        }
    }

    public function test_it_does_not_wait_on_other_errors(): void
    {
        $connector = $this->connector(failures: 100, message: 'password authentication failed');

        try {
            $connector->createConnection('dsn', [], []);
            $this->fail('Une exception était attendue.');
        } catch (PDOException) {
            $this->assertSame(1, $connector->attempts);
        }
    }

    public function test_laravel_uses_this_connector_for_postgresql(): void
    {
        $this->assertInstanceOf(RetryingPostgresConnector::class, $this->app->make('db.connector.pgsql'));
    }

    private function connector(int $failures, string $message): RetryingPostgresConnector
    {
        return new class($failures, $message) extends RetryingPostgresConnector
        {
            public int $attempts = 0;

            public function __construct(private int $failures, private string $message) {}

            protected function openConnection($dsn, $username, #[\SensitiveParameter] $password, $options)
            {
                if (++$this->attempts <= $this->failures) {
                    throw new PDOException($this->message);
                }

                return new PDO('sqlite::memory:');
            }
        };
    }
}
