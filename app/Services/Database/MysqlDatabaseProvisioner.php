<?php

declare(strict_types=1);

namespace App\Services\Database;

use App\Enums\DatabaseDriver;
use App\Exceptions\TenantException;
use App\Models\Central\TenantDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use PDOException;

/** Creates server resources with an administrative connection, never runtime credentials. */
final class MysqlDatabaseProvisioner
{
    public function create(TenantDatabase $database): void
    {
        $schema = $this->schemaName($database);
        $username = $this->username($database);
        $host = (string) config('tenancy.mysql_user_host', 'localhost');
        if ($host === '' || mb_strlen($host) > 255) {
            throw new TenantException('Configure a valid tenant MySQL account host.');
        }
        $password = Str::random(48);
        $server = $this->server();
        try {
            $pdo = $server->getPdo();
            // Never use IF NOT EXISTS: a collision must not adopt someone else's data.
            $pdo->exec('CREATE DATABASE `'.$schema.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $database->update([
                'database' => $schema, 'host' => $server->getConfig('host'),
                'port' => (string) $server->getConfig('port'), 'path' => null,
                'connection_options' => [
                    'resource_id' => $database->id,
                    'unix_socket' => $server->getConfig('unix_socket') ?? '',
                    'options' => $server->getConfig('options') ?? [],
                    'user_host' => $host,
                ],
            ]);
            $account = $pdo->quote($username).'@'.$pdo->quote($host);
            // Direct PDO avoids recording a generated password in Laravel query logs.
            $pdo->exec('CREATE USER '.$account.' IDENTIFIED BY '.$pdo->quote($password));
            $database->update(['username' => $username, 'password' => $password]);
            $pdo->exec('GRANT ALL PRIVILEGES ON `'.$schema.'`.* TO '.$account);
        } catch (PDOException) {
            throw new TenantException('MySQL provisioning failed. Verify the server configuration and provisioning account privileges.');
        } finally {
            $server->disconnect();
        }
    }

    public function discard(TenantDatabase $database): void
    {
        if ($database->database === null && $database->username === null) {
            return;
        }
        if (($database->database !== null && $database->database !== $this->schemaName($database))
            || ($database->username !== null && $database->username !== $this->username($database))) {
            throw new TenantException('Refusing to remove MySQL resources outside their generated tenant identifiers.');
        }
        $server = $this->server();
        try {
            if ((string) $database->host !== (string) $server->getConfig('host')
                || (string) $database->port !== (string) $server->getConfig('port')) {
                throw new TenantException('The configured provisioning server does not match this tenant database.');
            }
            $pdo = $server->getPdo();
            if ($database->database !== null) {
                $pdo->exec('DROP DATABASE IF EXISTS `'.$database->database.'`');
            }
            if ($database->username !== null) {
                $host = $database->connection_options['user_host'] ?? null;
                if (! is_string($host) || $host === '') {
                    throw new TenantException('The tenant MySQL account host is missing.');
                }
                $pdo->exec('DROP USER IF EXISTS '.$pdo->quote($database->username).'@'.$pdo->quote($host));
            }
        } catch (PDOException) {
            throw new TenantException('MySQL cleanup failed. Check the provisioning account privileges.');
        } finally {
            $server->disconnect();
        }
    }

    private function server(): \Illuminate\Database\Connection
    {
        $config = DB::connection((string) config('tenancy.provisioning_connection', 'mysql'))->getConfig();
        if (($config['driver'] ?? null) !== 'mysql') {
            throw new TenantException('The tenant provisioning connection must use MySQL.');
        }
        // A provisioning account must work without a pre-existing default schema.
        unset($config['url'], $config['name']);
        $config['database'] = '';

        return DB::build($config);
    }

    private function schemaName(TenantDatabase $database): string
    {
        if ($database->driver !== DatabaseDriver::MYSQL || ! Str::isUlid($database->id) || ! Str::isUlid($database->tenant_id)) {
            throw new TenantException('MySQL resources require generated tenant and database identifiers.');
        }
        // Alphanumeric names avoid wildcard semantics in schema-level GRANTs.
        $prefix = str_replace('_', '', (string) config('tenancy.database_name_prefix', 'tenant_'));
        $resourceId = $database->connection_options['resource_id'] ?? $database->id;
        if (! Str::isUlid($resourceId)) {
            throw new TenantException('Invalid MySQL resource identifier.');
        }
        $name = mb_strtolower($prefix.$database->tenant_id.$resourceId);
        if (! preg_match('/^[a-z][a-z0-9]{0,63}$/', $name)) {
            throw new TenantException('Configure a short alphanumeric tenant database prefix.');
        }

        return $name;
    }

    private function username(TenantDatabase $database): string
    {
        return 'u'.mb_strtolower($database->connection_options['resource_id'] ?? $database->id);
    }
}
