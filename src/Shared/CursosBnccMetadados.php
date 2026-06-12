<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Metadados BNCC para Ensino Fundamental e Médio (idade em anos completos).
 */
final class CursosBnccMetadados
{
    public const CURSO_FUNDAMENTAL = 'Ensino Fundamental';

    public const CURSO_MEDIO = 'Ensino Médio';

    public const CURSO_EJA = EjaDefinicoes::CURSO_NOME;

    /** Educacenso: EF 9 anos — 1º ano (id 14) até 8º (21); 9º ano = 41. */
    private const ETAPA_EDUCACENSO_EF_1_ANO = 14;

    private const ETAPA_EDUCACENSO_EF_9_ANO = 41;

    /**
     * Código da etapa Educacenso para o nº ano do Ensino Fundamental (1–9).
     *
     * @see database/sqls/inserts/public.etapa_educacenso.sql
     */
    public static function etapaEducacensoEnsinoFundamental(int $numeroAno): int
    {
        if ($numeroAno === 9) {
            return self::ETAPA_EDUCACENSO_EF_9_ANO;
        }

        if ($numeroAno >= 1 && $numeroAno <= 8) {
            return self::ETAPA_EDUCACENSO_EF_1_ANO + $numeroAno - 1;
        }

        throw new \InvalidArgumentException('Ano do Ensino Fundamental inválido: '.$numeroAno);
    }

    /**
     * @return list<array{
     *   nm_serie: string,
     *   etapa_curso: int,
     *   etapa_educacenso: int,
     *   subetapa: string,
     *   concluinte: int,
     *   idade_inicial: int,
     *   idade_final: int,
     *   idade_ideal: int,
     *   carga_horaria: int,
     *   dias_letivos: int
     * }>
     */
    public static function seriesEnsinoFundamental(): array
    {
        $series = [];
        $idadeBase = 6;

        for ($ano = 1; $ano <= 9; $ano++) {
            $idade = $idadeBase + $ano - 1;
            $series[] = [
                'nm_serie' => $ano.'º ano',
                'etapa_curso' => $ano,
                'etapa_educacenso' => self::etapaEducacensoEnsinoFundamental($ano),
                'subetapa' => $ano.'º ano',
                'concluinte' => $ano === 9 ? 2 : 1,
                'idade_inicial' => $idade,
                'idade_final' => $idade,
                'idade_ideal' => $idade,
                'carga_horaria' => 800,
                'dias_letivos' => 200,
            ];
        }

        return $series;
    }

    /**
     * @return list<array{
     *   nm_serie: string,
     *   etapa_curso: int,
     *   etapa_educacenso: int,
     *   subetapa: string,
     *   concluinte: int,
     *   idade_inicial: int,
     *   idade_final: int,
     *   idade_ideal: int,
     *   carga_horaria: int,
     *   dias_letivos: int
     * }>
     */
    public static function seriesEnsinoMedio(): array
    {
        $series = [];
        $idades = [15, 16, 17];

        foreach ($idades as $i => $idade) {
            $ano = $i + 1;
            $series[] = [
                'nm_serie' => $ano.'º ano',
                'etapa_curso' => $ano,
                'etapa_educacenso' => $ano + 24,
                'subetapa' => $ano.'º ano',
                'concluinte' => $ano === 3 ? 2 : 1,
                'idade_inicial' => $idade,
                'idade_final' => $idade,
                'idade_ideal' => $idade,
                'carga_horaria' => 800,
                'dias_letivos' => 200,
            ];
        }

        return $series;
    }

    /**
     * @return list<array{nm_serie: string, etapa_curso: int, etapa_educacenso: int, subetapa: string, concluinte: int, idade_inicial: int, idade_final: int, idade_ideal: int}>
     */
    /**
     * @return list<array{
     *   nm_serie: string,
     *   etapa_curso: int,
     *   etapa_educacenso: int,
     *   subetapa: string,
     *   concluinte: int,
     *   idade_inicial: int,
     *   idade_final: int,
     *   idade_ideal: int,
     *   carga_horaria: int,
     *   dias_letivos: int
     * }>
     */
    public static function seriesEja(): array
    {
        return EjaDefinicoes::seriesPadrao();
    }

    public static function seriesBnccInfantil(): array
    {
        return [
            [
                'nm_serie' => 'Berçário I',
                'etapa_curso' => 1,
                'etapa_educacenso' => EducacaoInfantilDefinicoes::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Creche',
                'concluinte' => 1,
                'idade_inicial' => 0,
                'idade_final' => 1,
                'idade_ideal' => 1,
            ],
            [
                'nm_serie' => 'Berçário II',
                'etapa_curso' => 2,
                'etapa_educacenso' => EducacaoInfantilDefinicoes::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Creche',
                'concluinte' => 1,
                'idade_inicial' => 1,
                'idade_final' => 2,
                'idade_ideal' => 2,
            ],
            [
                'nm_serie' => 'Maternal',
                'etapa_curso' => 3,
                'etapa_educacenso' => EducacaoInfantilDefinicoes::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Creche',
                'concluinte' => 1,
                'idade_inicial' => 2,
                'idade_final' => 3,
                'idade_ideal' => 3,
            ],
            [
                'nm_serie' => 'Pré-Escolar',
                'etapa_curso' => 4,
                'etapa_educacenso' => EducacaoInfantilDefinicoes::ETAPA_EDUCACENSO_PRE_ESCOLA,
                'subetapa' => 'Pré-escola',
                'concluinte' => 2,
                'idade_inicial' => 4,
                'idade_final' => 5,
                'idade_ideal' => 5,
            ],
        ];
    }
}
