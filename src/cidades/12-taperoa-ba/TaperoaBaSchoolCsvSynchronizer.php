<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\TaperoaBa;

use iEducar\Packages\BuritiSetup\Shared\AbstractInepMunicipalSchoolCsvSynchronizer;

/**
 * Cria ou atualiza escolas municipais a partir do CSV oficial (INEP, endereço, zona, e-mail).
 */
final class TaperoaBaSchoolCsvSynchronizer extends AbstractInepMunicipalSchoolCsvSynchronizer
{
    protected function csvBasename(): string
    {
        return 'taperoa-ba.csv';
    }

    protected function inepFonteTag(): string
    {
        return 'setup-taperoa-ba.csv';
    }

    protected function ibgeMunicipio(): string
    {
        return TaperoaBaMunicipalData::IBGE_MUNICIPIO;
    }

    protected function defaultCepDigits(): string
    {
        return (string) TaperoaBaMunicipalData::CEP;
    }

    protected function csvNotFoundMessage(): string
    {
        return 'Arquivo taperoa-ba.csv não encontrado. Use o CSV em buriti/i-educar-setup-package/database/seeders/Setup/data/ ou copie para database/seeders/Setup/data/ no app.';
    }

    protected function syncSuccessLogLine(int $count): string
    {
        return "CSV Taperoá: {$count} escolas sincronizadas (criação/atualização).";
    }
}
