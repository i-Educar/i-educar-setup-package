<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Raiz do pacote no filesystem (independente da pasta da cidade em {@see src/cidades/};
 * Milagres/BA usa {@see src/MilagresBa/} para PSR-4 alinhado ao prefixo `BuritiSetup\` → `src/`).
 */
final class PackagePaths
{
    public static function repositoryRoot(): string
    {
        return dirname(__DIR__, 2);
    }

    public static function seedersSetupDataFile(string $filename): string
    {
        return self::repositoryRoot() . '/database/seeders/Setup/data/' . ltrim($filename, '/');
    }
}
