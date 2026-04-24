<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\CentralBa;

use iEducar\Packages\BuritiSetup\Shared\AbstractInepMunicipalSchoolCsvSynchronizer;

/**
 * Importa/atualiza escolas de Central/BA a partir do CSV oficial (INEP, endereço, zona, e-mail).
 */
final class CentralBaSchoolCsvSynchronizer extends AbstractInepMunicipalSchoolCsvSynchronizer
{
    protected function csvBasename(): string
    {
        return 'central-BA.csv';
    }

    protected function inepFonteTag(): string
    {
        return 'setup-central-ba.csv';
    }

    protected function ibgeMunicipio(): string
    {
        return CentralBaMunicipalData::IBGE_MUNICIPIO;
    }

    protected function defaultCepDigits(): string
    {
        return (string) CentralBaMunicipalData::CEP;
    }

    protected function csvNotFoundMessage(): string
    {
        return 'Arquivo central-BA.csv não encontrado. Use o CSV em buriti/i-educar-setup-package/database/seeders/Setup/data/ ou copie para database/seeders/Setup/data/ no app.';
    }

    protected function syncSuccessLogLine(int $count): string
    {
        return "CSV Central/BA: {$count} escolas sincronizadas (criação/atualização).";
    }
}
