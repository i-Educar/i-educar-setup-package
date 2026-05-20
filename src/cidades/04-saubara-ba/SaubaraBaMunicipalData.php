<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\SaubaraBa;

use iEducar\Modules\Educacenso\Model\FormacaoContinuada;

/**
 * Dados oficiais do município para o setup Saubara/BA.
 */
final class SaubaraBaMunicipalData
{
    public const NOME_PREFEITO = 'Felipe Suzart da Silva';

    public const NOME_SECRETARIA_EDUCACAO = 'Marciene Oliveira de Araújo da Silva';

    public const ATO_SECRETARIA = 'Decreto 1989/2025';

    public const NOME_INSTITUICAO = 'Prefeitura Municipal de Saubara';

    public const ORGAO_REGIONAL = 'SMED';

    public const CIDADE = 'Saubara';

    public const UF = 'BA';

    /** CEP da sede (sem hífen; numérico no cadastro legado). */
    public const CEP = 44245000;

    public const IBGE_MUNICIPIO = '2929750';

    /** Média mínima para aprovação (50% no arranjo conceitual interno 0–10). */
    public const MEDIA_APROVACAO = 5.0;

    public const NOME_REGRA_AVALIACAO = 'Rede municipal — Saubara/BA (qualitativa S/A/T/I)';

    public const NOME_TABELA_CONCEITOS = 'Saubara/BA — conceitos S/A/T/I';

    public const CURSO_EDUCACAO_INFANTIL = 'Educação Infantil';

    /** Carga horária anual e dias letivos por grupo (rede municipal). */
    public const CARGA_HORARIA_SERIE_INFANTIL = 800;

    public const DIAS_LETIVOS_SERIE_INFANTIL = 200;

    /** @see FormacaoContinuada::CRECHE */
    public const ETAPA_EDUCACENSO_CRECHE = 1;

    /** @see FormacaoContinuada::PRE_ESCOLA */
    public const ETAPA_EDUCACENSO_PRE_ESCOLA = 2;

    /**
     * Séries antigas do arranjo BNCC genérico (4 etapas) — desativadas quando sem turmas ativas.
     *
     * @var list<string>
     */
    public const SERIES_INFANTIL_LEGADO_DESATIVAR = [
        'Berçário I',
        'Berçário II',
        'Maternal',
        'Pré-Escolar',
        'Pré-escola',
        'Pre-Escolar',
    ];

    /**
     * Educação Infantil municipal: 5 grupos (3 berçário + 2 pré-escola), 800 h e 200 dias letivos cada.
     *
     * @return list<array{
     *   nm_serie: string,
     *   etapa_curso: int,
     *   etapa_educacenso: int,
     *   subetapa: string,
     *   concluinte: int
     * }>
     */
    public static function seriesEducacaoInfantil(): array
    {
        return [
            [
                'nm_serie' => 'Grupo I',
                'etapa_curso' => 1,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Berçário — Creche',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Grupo II',
                'etapa_curso' => 2,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Berçário — Creche',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Grupo III',
                'etapa_curso' => 3,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Berçário — Creche',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Grupo 4',
                'etapa_curso' => 4,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_PRE_ESCOLA,
                'subetapa' => 'Pré-escola',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Grupo 5',
                'etapa_curso' => 5,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_PRE_ESCOLA,
                'subetapa' => 'Pré-escola',
                'concluinte' => 2,
            ],
        ];
    }

    /**
     * Ano letivo em que os trimestres municipais (datas fixas) são aplicados em pmieducar.ano_letivo_modulo.
     * Sobrescreva com env IEDUCAR_SAUBARA_ANO_LETIVO_TRIMESTRES se necessário.
     */
    public static function anoLetivoTrimestres(): int
    {
        $v = env('IEDUCAR_SAUBARA_ANO_LETIVO_TRIMESTRES');

        return $v !== null && $v !== '' ? (int) $v : (int) date('Y');
    }

    /**
     * Períodos I, II e III (dias letivos oficiais do calendário municipal).
     *
     * @return list<array{sequencial: int, data_inicio: string, data_fim: string, dias_letivos: int}>
     */
    public static function periodosModuloMunicipal(int $ano): array
    {
        return [
            [
                'sequencial' => 1,
                'data_inicio' => sprintf('%d-03-02', $ano),
                'data_fim' => sprintf('%d-05-29', $ano),
                'dias_letivos' => 68,
            ],
            [
                'sequencial' => 2,
                'data_inicio' => sprintf('%d-06-01', $ano),
                'data_fim' => sprintf('%d-09-12', $ano),
                'dias_letivos' => 66,
            ],
            [
                'sequencial' => 3,
                'data_inicio' => sprintf('%d-09-14', $ano),
                'data_fim' => sprintf('%d-12-16', $ano),
                'dias_letivos' => 66,
            ],
        ];
    }
}
