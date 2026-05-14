<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

use iEducar\Packages\BuritiSetup\Shared\AbstractInepMunicipalSchoolCsvSynchronizer;

/**
 * Cria ou atualiza escolas municipais a partir do CSV oficial (INEP, endereço, zona, e-mail).
 */
final class AmeliaRodriguesBaSchoolCsvSynchronizer extends AbstractInepMunicipalSchoolCsvSynchronizer
{
    protected function csvBasename(): string
    {
        return 'ameliarodrigues-BA.csv';
    }

    protected function inepFonteTag(): string
    {
        return 'setup-amelia-rodrigues-ba.csv';
    }

    protected function ibgeMunicipio(): string
    {
        return AmeliaRodriguesBaMunicipalData::IBGE_MUNICIPIO;
    }

    protected function defaultCepDigits(): string
    {
        return (string) AmeliaRodriguesBaMunicipalData::CEP;
    }

    protected function csvNotFoundMessage(): string
    {
        return 'Arquivo ameliarodrigues-BA.csv não encontrado. Use o CSV em buriti/i-educar-setup-package/database/seeders/Setup/data/ ou copie para database/seeders/Setup/data/ no app.';
    }

    protected function syncSuccessLogLine(int $count): string
    {
        return "CSV Amélia Rodrigues: {$count} escolas sincronizadas (criação/atualização).";
    }
}
