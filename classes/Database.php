<?php

declare(strict_types=1);

class Database
{
    public function __construct(private readonly array $config)
    {
    }

    public function getConnection(): PDO
    {
        $host = $this->config['host'];
        $port = $this->config['port'] ?? '3306';
        $database = $this->config['database'];
        $charset = $this->config['charset'] ?? 'utf8mb4';

        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $host, $port, $database, $charset);

        return new PDO(
            $dsn,
            $this->config['username'] ?? '',
            $this->config['password'] ?? '',
            $this->config['options'] ?? []
        );
    }
}
