<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\MunizFerreiraBa;

use iEducar\Packages\BuritiSetup\Shared\AbstractInepMunicipalSchoolCsvSynchronizer;

/**
 * Cria ou atualiza escolas municipais a partir do CSV (INEP, endereço, zona, e-mail).
 */
final class MunizFerreiraBaSchoolCsvSynchronizer extends AbstractInepMunicipalSchoolCsvSynchronizer
{
    protected function csvBasename(): string
    {
        return 'munizferreira-BA.csv';
    }

    protected function inepFonteTag(): string
    {
        return 'setup-muniz-ferreira-ba.csv';
    }

    protected function ibgeMunicipio(): string
    {
        return MunizFerreiraBaMunicipalData::IBGE_MUNICIPIO;
    }

    protected function defaultCepDigits(): string
    {
        return (string) MunizFerreiraBaMunicipalData::CEP;
    }

    protected function csvNotFoundMessage(): string
    {
        return 'Arquivo munizferreira-BA.csv não encontrado. Use o CSV em buriti/i-educar-setup-package/database/seeders/Setup/data/ ou copie para database/seeders/Setup/data/ no app.';
    }

    protected function syncSuccessLogLine(int $count): string
    {
        return "CSV Muniz Ferreira: {$count} escolas sincronizadas (criação/atualização).";
    }
}
