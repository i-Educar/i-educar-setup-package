<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\MilagresBa;

use iEducar\Packages\BuritiSetup\Shared\AbstractInepMunicipalSchoolCsvSynchronizer;

/**
 * Cria ou atualiza escolas municipais a partir do CSV (INEP, endereço, zona, e-mail).
 */
final class MilagresBaSchoolCsvSynchronizer extends AbstractInepMunicipalSchoolCsvSynchronizer
{
    protected function csvBasename(): string
    {
        return 'milagres.csv';
    }

    protected function inepFonteTag(): string
    {
        return 'setup-milagres-ba.csv';
    }

    protected function ibgeMunicipio(): string
    {
        return MilagresBaMunicipalData::IBGE_MUNICIPIO;
    }

    protected function defaultCepDigits(): string
    {
        return (string) MilagresBaMunicipalData::CEP;
    }

    protected function csvNotFoundMessage(): string
    {
        return 'Arquivo milagres.csv não encontrado. Use o CSV em buriti/i-educar-setup-package/database/seeders/Setup/data/ ou copie para database/seeders/Setup/data/ no app.';
    }

    protected function syncSuccessLogLine(int $count): string
    {
        return "CSV Milagres: {$count} escolas sincronizadas (criação/atualização).";
    }
}
