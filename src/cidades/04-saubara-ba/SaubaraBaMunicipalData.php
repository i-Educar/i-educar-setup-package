<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\SaubaraBa;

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
