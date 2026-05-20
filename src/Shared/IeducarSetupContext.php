<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use iEducar\Packages\BuritiSetup\Console\Commands\IeducarSetup;

/**
 * Contexto da execução atual de {@see IeducarSetup}
 * (lido pelos seeders municipais no mesmo processo PHP).
 */
final class IeducarSetupContext
{
    private static string $educacaoInfantilPadrao = EducacaoInfantilSetupPadrao::PADRAO;

    public static function setEducacaoInfantilPadrao(string $padrao): void
    {
        self::$educacaoInfantilPadrao = EducacaoInfantilSetupPadrao::resolve($padrao);
    }

    public static function educacaoInfantilPadrao(): string
    {
        return self::$educacaoInfantilPadrao;
    }

    public static function reset(): void
    {
        self::$educacaoInfantilPadrao = EducacaoInfantilSetupPadrao::PADRAO;
    }
}
