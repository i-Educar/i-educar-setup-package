<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\SaubaraBa;

use iEducar\Packages\BuritiSetup\Shared\AbstractInepMunicipalSchoolCsvSynchronizer;

/**
 * Cria ou atualiza escolas municipais a partir do CSV oficial (INEP, endereço, zona, e-mail).
 */
final class SaubaraBaSchoolCsvSynchronizer extends AbstractInepMunicipalSchoolCsvSynchronizer
{
    protected function csvBasename(): string
    {
        return 'saubara-ba.csv';
    }

    protected function inepFonteTag(): string
    {
        return 'setup-saubara-ba.csv';
    }

    protected function ibgeMunicipio(): string
    {
        return SaubaraBaMunicipalData::IBGE_MUNICIPIO;
    }

    protected function defaultCepDigits(): string
    {
        return '44220000';
    }

    protected function csvNotFoundMessage(): string
    {
        return 'Arquivo saubara-ba.csv não encontrado. Use o CSV em buriti/i-educar-setup-package/database/seeders/Setup/data/ ou copie para database/seeders/Setup/data/ no app.';
    }

    protected function syncSuccessLogLine(int $count): string
    {
        return "CSV Saubara: {$count} escolas sincronizadas (criação/atualização).";
    }
}
