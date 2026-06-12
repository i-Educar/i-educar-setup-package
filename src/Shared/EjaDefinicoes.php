<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Curso e séries padrão da EJA (Educacenso modalidade 3) para redes municipais.
 *
 * Organização nacional (Res. CNE/CEB nº 1/2021 e nº 3/2010): regime semestral por segmento,
 * idade mínima de 15 anos (EF) e 18 anos (EM), curso sem «padrão ano escolar» (matrícula por semestre).
 *
 * Municípios podem sobrescrever via {@see EjaMunicipalProfileResolver}.
 */
final class EjaDefinicoes
{
    public const CURSO_NOME = 'Educação de Jovens e Adultos - EJA';

    public const CURSO_SIGLA = 'EJA';

    public const TIPO_REGIME_SEMESTRAL = 'Semestral';

    /** {@see \iEducar\Modules\Educacenso\Model\ModalidadeCurso::EJA} */
    public const MODALIDADE_CURSO = 3;

    /** Res. CNE/CEB nº 3/2010 e nº 1/2021 — EF (1º e 2º segmentos). */
    public const IDADE_MINIMA_ENSINO_FUNDAMENTAL = 15;

    /** Res. CNE/CEB nº 3/2010 e nº 1/2021 — EM (3º segmento). */
    public const IDADE_MINIMA_ENSINO_MEDIO = 18;

    /** Teto prático para faixa etária de adultos na matrícula. */
    public const IDADE_MAXIMA_EJA = 99;

    /** Educacenso: EJA - Ensino Fundamental - Anos iniciais */
    public const ETAPA_EDUCACENSO_EF_INICIAIS = 69;

    /** Educacenso: EJA - Ensino Fundamental - Anos finais */
    public const ETAPA_EDUCACENSO_EF_FINAIS = 70;

    /** Educacenso: EJA - Ensino Médio */
    public const ETAPA_EDUCACENSO_MEDIO = 71;

    /** Educacenso: EJA - Ensino Fundamental - Anos iniciais e Anos finais (multisseriada) */
    public const ETAPA_EDUCACENSO_EF_INTEGRADA = 72;

    /**
     * Séries semestrais padrão: 2 semestres por segmento Educacenso (EF inicial, EF final, EM).
     *
     * Cargas horárias por semestre refletem os mínimos nacionais do segmento (Res. CNE/CEB nº 1/2021):
     * EF inicial flexível (~400 h/semestre), EF final 1.600 h no segmento (800 h/semestre), EM 1.200 h (600 h/semestre).
     *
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
     *   dias_letivos: int,
     *   bloquear_matricula_faixa_etaria: bool,
     *   alerta_faixa_etaria: bool
     * }>
     */
    public static function seriesPadrao(): array
    {
        return [
            self::semestre(
                rotuloSegmento: 'Ensino Fundamental - Anos iniciais',
                numeroSemestre: 1,
                etapaEducacenso: self::ETAPA_EDUCACENSO_EF_INICIAIS,
                etapaCurso: 1,
                idadeMinima: self::IDADE_MINIMA_ENSINO_FUNDAMENTAL,
                cargaHoraria: 400,
                diasLetivos: 100,
                concluinte: false,
            ),
            self::semestre(
                rotuloSegmento: 'Ensino Fundamental - Anos iniciais',
                numeroSemestre: 2,
                etapaEducacenso: self::ETAPA_EDUCACENSO_EF_INICIAIS,
                etapaCurso: 2,
                idadeMinima: self::IDADE_MINIMA_ENSINO_FUNDAMENTAL,
                cargaHoraria: 400,
                diasLetivos: 100,
                concluinte: false,
            ),
            self::semestre(
                rotuloSegmento: 'Ensino Fundamental - Anos finais',
                numeroSemestre: 1,
                etapaEducacenso: self::ETAPA_EDUCACENSO_EF_FINAIS,
                etapaCurso: 3,
                idadeMinima: self::IDADE_MINIMA_ENSINO_FUNDAMENTAL,
                cargaHoraria: 800,
                diasLetivos: 200,
                concluinte: false,
            ),
            self::semestre(
                rotuloSegmento: 'Ensino Fundamental - Anos finais',
                numeroSemestre: 2,
                etapaEducacenso: self::ETAPA_EDUCACENSO_EF_FINAIS,
                etapaCurso: 4,
                idadeMinima: self::IDADE_MINIMA_ENSINO_FUNDAMENTAL,
                cargaHoraria: 800,
                diasLetivos: 200,
                concluinte: true,
            ),
            self::semestre(
                rotuloSegmento: 'Ensino Médio',
                numeroSemestre: 1,
                etapaEducacenso: self::ETAPA_EDUCACENSO_MEDIO,
                etapaCurso: 5,
                idadeMinima: self::IDADE_MINIMA_ENSINO_MEDIO,
                cargaHoraria: 600,
                diasLetivos: 150,
                concluinte: false,
            ),
            self::semestre(
                rotuloSegmento: 'Ensino Médio',
                numeroSemestre: 2,
                etapaEducacenso: self::ETAPA_EDUCACENSO_MEDIO,
                etapaCurso: 6,
                idadeMinima: self::IDADE_MINIMA_ENSINO_MEDIO,
                cargaHoraria: 600,
                diasLetivos: 150,
                concluinte: true,
            ),
        ];
    }

    /**
     * @return list<int>
     */
    public static function anosLetivosPadrao(): array
    {
        return [(int) date('Y')];
    }

    public static function configPadrao(): EjaMunicipalConfig
    {
        return new EjaMunicipalConfig(
            cursoNome: self::CURSO_NOME,
            series: self::seriesPadrao(),
            anosLetivos: self::anosLetivosPadrao(),
        );
    }

    /**
     * Modelo antigo (3 etapas anuais) → 1º semestre do segmento no padrão semestral atual.
     *
     * @return array<string, string> nome legado => nome canônico semestral
     */
    public static function mapeamentoSeriesLegadas(): array
    {
        return [
            'EJA - Ensino Fundamental - Anos iniciais' => 'EJA - Ensino Fundamental - Anos iniciais - 1º semestre',
            'EJA - Ensino Fundamental - Anos finais' => 'EJA - Ensino Fundamental - Anos finais - 1º semestre',
            'EJA - Ensino Médio' => 'EJA - Ensino Médio - 1º semestre',
        ];
    }

    public static function serieLegadaEquivalente(string $nomeLegado): ?string
    {
        return self::mapeamentoSeriesLegadas()[$nomeLegado] ?? null;
    }

    /**
     * Cadeia esperada de enturmação (6 semestres → 5 ligações série→série).
     *
     * @return list<string>
     */
    public static function nomesSeriesSequenciaEnturmacao(): array
    {
        return array_column(self::seriesPadrao(), 'nm_serie');
    }

    private static function semestre(
        string $rotuloSegmento,
        int $numeroSemestre,
        int $etapaEducacenso,
        int $etapaCurso,
        int $idadeMinima,
        int $cargaHoraria,
        int $diasLetivos,
        bool $concluinte,
    ): array {
        $nome = sprintf('EJA - %s - %dº semestre', $rotuloSegmento, $numeroSemestre);

        return [
            'nm_serie' => $nome,
            'etapa_curso' => $etapaCurso,
            'etapa_educacenso' => $etapaEducacenso,
            'subetapa' => sprintf('%dº semestre', $numeroSemestre),
            'concluinte' => $concluinte ? 2 : 1,
            'idade_inicial' => $idadeMinima,
            'idade_final' => self::IDADE_MAXIMA_EJA,
            'idade_ideal' => $idadeMinima,
            'carga_horaria' => $cargaHoraria,
            'dias_letivos' => $diasLetivos,
            'bloquear_matricula_faixa_etaria' => true,
            'alerta_faixa_etaria' => false,
        ];
    }
}
