<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\TanquinhoBa;

use iEducar\Packages\BuritiSetup\Shared\AbstractInepMunicipalSchoolCsvSynchronizer;

/**
 * Cria ou atualiza escolas municipais a partir do CSV oficial (INEP, endereço, zona, e-mail).
 */
final class TanquinhoBaSchoolCsvSynchronizer extends AbstractInepMunicipalSchoolCsvSynchronizer
{
    protected function csvBasename(): string
    {
        return 'tanquinho-BA.csv';
    }

    protected function inepFonteTag(): string
    {
        return 'setup-tanquinho-ba.csv';
    }

    protected function ibgeMunicipio(): string
    {
        return TanquinhoBaMunicipalData::IBGE_MUNICIPIO;
    }

    protected function defaultCepDigits(): string
    {
        return (string) TanquinhoBaMunicipalData::CEP;
    }

    protected function csvNotFoundMessage(): string
    {
        return 'Arquivo tanquinho-BA.csv não encontrado. Use o CSV em buriti/i-educar-setup-package/database/seeders/Setup/data/ ou copie para database/seeders/Setup/data/ no app.';
    }

    protected function syncSuccessLogLine(int $count): string
    {
        return "CSV Tanquinho: {$count} escolas sincronizadas (criação/atualização).";
    }
}

