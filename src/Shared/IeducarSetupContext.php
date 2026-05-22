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

    /** No {@see IeducarSetup} / {@see SetupCadastroComumService}: Ensino Médio só como curso (sem séries). */
    private static bool $ensinoMedioApenasCursoNoFluxoPadrao = true;

    public static function setEducacaoInfantilPadrao(string $padrao): void
    {
        self::$educacaoInfantilPadrao = EducacaoInfantilSetupPadrao::resolve($padrao);
    }

    public static function educacaoInfantilPadrao(): string
    {
        return self::$educacaoInfantilPadrao;
    }

    public static function setEnsinoMedioApenasCursoNoFluxoPadrao(bool $apenasCurso): void
    {
        self::$ensinoMedioApenasCursoNoFluxoPadrao = $apenasCurso;
    }

    public static function ensinoMedioApenasCursoNoFluxoPadrao(): bool
    {
        return self::$ensinoMedioApenasCursoNoFluxoPadrao;
    }

    public static function reset(): void
    {
        self::$educacaoInfantilPadrao = EducacaoInfantilSetupPadrao::PADRAO;
        self::$ensinoMedioApenasCursoNoFluxoPadrao = true;
    }
}
