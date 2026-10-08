<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Confere, no multi-tenant, se o slug municipal é o da conexão atual
 * antes de qualquer seed.
 */
final class SetupTenantGuard
{
    public const SLUG_PADRAO_NACIONAL = 'default-br';

    public const SLUG_GENERICO_SEM_CIDADE = 'municipio-generico-br';

    public static function pin(string $slug): string
    {
        $slug = strtolower(trim($slug));
        $connection = self::requestedConnection();

        if (!is_array(config('database.connections.' . $connection))) {
            throw new SetupOnWrongDatabase(
                "A conexão \"{$connection}\" não existe. Use DB_CONNECTION ou --database com o nome da conexão deste município."
            );
        }

        self::activate($connection);

        if (!self::multiTenant()) {
            return $connection;
        }

        $entry = self::catalogEntry($connection);

        if ($entry === null) {
            throw new SetupOnWrongDatabase(
                "A conexão \"{$connection}\" não está no catálogo de municípios. O setup não altera base sem esse vínculo."
            );
        }

        if ($slug === self::SLUG_GENERICO_SEM_CIDADE) {
            throw new SetupOnWrongDatabase(
                'Defina a cidade e a UF deste município (IEDUCAR_MUNICIPIO_BASE_CIDADE e IEDUCAR_MUNICIPIO_BASE_UF) iguais ao catálogo da conexão antes do setup.'
            );
        }

        $expected = self::entrySlug($entry);
        $city = (string) ($entry['city'] ?? '');
        $uf = (string) ($entry['uf'] ?? '');

        if ($slug !== self::SLUG_PADRAO_NACIONAL && $expected !== $slug) {
            throw new SetupOnWrongDatabase(
                "O slug \"{$slug}\" não é desta base. A conexão \"{$connection}\" está no catálogo como \"{$expected}\" ({$city}/{$uf})."
            );
        }

        self::assertMigrated($connection);
        self::assertInstitution($connection, $slug);
        self::assertLiveDatabaseName($connection);

        return $connection;
    }

    public static function slugFromCity(string $city, string $uf): string
    {
        $ascii = strtr(mb_strtolower(trim($city)), self::accents());
        $ascii = preg_replace('/[^a-z0-9]+/', '-', $ascii) ?? '';
        $ascii = trim($ascii, '-');
        $uf = strtolower(trim($uf));

        if ($ascii === '' || $uf === '') {
            return '';
        }

        return $ascii . '-' . $uf;
    }

    /**
     * @return array{--class: class-string, --force: true, --database: string}
     */
    public static function seed(string $class, string $connection): array
    {
        return [
            '--class' => $class,
            '--force' => true,
            '--database' => $connection,
        ];
    }

    private static function requestedConnection(): string
    {
        $argv = $_SERVER['argv'] ?? [];

        foreach ($argv as $index => $argument) {
            if (str_starts_with((string) $argument, '--database=')) {
                return substr((string) $argument, strlen('--database='));
            }

            if ($argument === '--database' && isset($argv[$index + 1])) {
                return (string) $argv[$index + 1];
            }
        }

        return (string) config('database.default');
    }

    private static function activate(string $connection): void
    {
        $database = (string) config('database.connections.' . $connection . '.database');

        config([
            'database.default' => $connection,
            'legacy.app.database.dbname' => $database,
        ]);

        DB::setDefaultConnection($connection);
    }

    private static function multiTenant(): bool
    {
        return filter_var(config('app.multi_tenant'), FILTER_VALIDATE_BOOLEAN);
    }

    /** @return array<string, mixed>|null */
    private static function catalogEntry(string $connection): ?array
    {
        $catalog = config('tenants.catalog');

        if (!is_array($catalog)) {
            return null;
        }

        foreach ($catalog as $entry) {
            if (is_array($entry) && ($entry['connection'] ?? null) === $connection) {
                return $entry;
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $entry */
    private static function entrySlug(array $entry): string
    {
        $explicit = strtolower(trim((string) ($entry['slug'] ?? '')));

        if ($explicit !== '') {
            return $explicit;
        }

        return self::slugFromCity((string) ($entry['city'] ?? ''), (string) ($entry['uf'] ?? ''));
    }

    private static function assertMigrated(string $connection): void
    {
        try {
            $row = DB::connection($connection)->selectOne("select to_regclass('pmieducar.instituicao') as rel");
        } catch (Throwable $e) {
            throw new SetupOnWrongDatabase(
                "Não foi possível abrir a conexão \"{$connection}\": " . $e->getMessage()
            );
        }

        if ($row === null || empty($row->rel)) {
            throw new SetupOnWrongDatabase(
                "A conexão \"{$connection}\" ainda não tem pmieducar.instituicao. Rode o migrate com DB_CONNECTION={$connection} e --database={$connection} antes do setup."
            );
        }
    }

    private static function assertInstitution(string $connection, string $slug): void
    {
        if ($slug === self::SLUG_PADRAO_NACIONAL) {
            return;
        }

        $rows = DB::connection($connection)->table('pmieducar.instituicao')->get(['cidade', 'ref_sigla_uf']);

        foreach ($rows as $row) {
            $city = (string) ($row->cidade ?? '');

            if (self::isPlaceholder($city)) {
                continue;
            }

            $current = self::slugFromCity($city, (string) ($row->ref_sigla_uf ?? ''));

            if ($current !== '' && $current !== $slug) {
                throw new SetupOnWrongDatabase(
                    "Esta base já é de {$city}/" . ($row->ref_sigla_uf ?? '') . " (\"{$current}\"). O slug \"{$slug}\" não será aplicado."
                );
            }
        }
    }

    private static function assertLiveDatabaseName(string $connection): void
    {
        $expected = (string) config('database.connections.' . $connection . '.database');

        if ($expected === '') {
            throw new SetupOnWrongDatabase(
                "A conexão \"{$connection}\" não tem nome de banco. Preencha database em config/database.tenants.php."
            );
        }

        $row = DB::connection($connection)->selectOne('select current_database() as name');
        $actual = (string) ($row->name ?? '');

        if ($actual !== $expected) {
            throw new SetupOnWrongDatabase(
                "A conexão \"{$connection}\" abriu o banco \"{$actual}\", diferente do configurado. O setup foi interrompido."
            );
        }
    }

    private static function isPlaceholder(string $city): bool
    {
        $ascii = strtr(mb_strtolower(trim($city)), self::accents());
        $ascii = trim(preg_replace('/[^a-z0-9]+/', ' ', $ascii) ?? '');

        return in_array($ascii, ['', 'modelopolis', 'municipio generico'], true);
    }

    /** @return array<string, string> */
    private static function accents(): array
    {
        return [
            'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'ä' => 'a',
            'é' => 'e', 'ê' => 'e', 'ë' => 'e',
            'í' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ü' => 'u',
            'ç' => 'c',
        ];
    }
}
