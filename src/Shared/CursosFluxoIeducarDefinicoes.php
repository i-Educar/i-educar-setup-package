<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Parâmetros de curso alinhados ao fluxo de matrícula/enturmação do i-Educar.
 *
 * @see \iEducar\Modules\Educacenso\Model\ModalidadeCurso
 */
final class CursosFluxoIeducarDefinicoes
{
    public const TIPO_AEE = 'aee';

    public const TIPO_AC = 'atividades_complementares';

    /** Educacenso: ensino regular (EI, EF, EM, AC). */
    public const MODALIDADE_ENSINO_REGULAR = 1;

    /** Educacenso: EJA. */
    public const MODALIDADE_EJA = 3;

    public static function classificarCurso(string $nmCurso): ?string
    {
        $normalizado = CursoGrupoMec::normalizarNome($nmCurso);

        if (self::ehAee($normalizado)) {
            return self::TIPO_AEE;
        }

        if (self::ehAc($normalizado)) {
            return self::TIPO_AC;
        }

        return CursoGrupoMec::grupoPorNomeCurso($nmCurso);
    }

    public static function modalidadeCursoEsperada(?string $classificacao): ?int
    {
        return match ($classificacao) {
            CursoGrupoMec::EJA => self::MODALIDADE_EJA,
            CursoGrupoMec::INFANTIL,
            CursoGrupoMec::FUNDAMENTAL,
            CursoGrupoMec::MEDIO,
            self::TIPO_AEE,
            self::TIPO_AC => self::MODALIDADE_ENSINO_REGULAR,
            default => null,
        };
    }

    public static function padraoAnoEscolarEsperado(?string $classificacao): ?bool
    {
        return match ($classificacao) {
            CursoGrupoMec::INFANTIL,
            CursoGrupoMec::FUNDAMENTAL,
            CursoGrupoMec::MEDIO,
            self::TIPO_AEE => true,
            CursoGrupoMec::EJA,
            self::TIPO_AC => false,
            default => null,
        };
    }

    public static function exigeSequenciaEnturmacao(?string $classificacao): bool
    {
        return in_array($classificacao, [
            CursoGrupoMec::INFANTIL,
            CursoGrupoMec::FUNDAMENTAL,
            CursoGrupoMec::MEDIO,
            CursoGrupoMec::EJA,
        ], true);
    }

    public static function exigeRegraAvaliacaoSerieAno(?string $classificacao): bool
    {
        return $classificacao !== null;
    }

    private static function ehAee(string $normalizado): bool
    {
        return str_contains($normalizado, 'aee')
            || str_contains($normalizado, 'atendimento educacional especializado');
    }

    private static function ehAc(string $normalizado): bool
    {
        return str_contains($normalizado, 'atividade complementar')
            || str_contains($normalizado, 'atividades complementares');
    }
}
