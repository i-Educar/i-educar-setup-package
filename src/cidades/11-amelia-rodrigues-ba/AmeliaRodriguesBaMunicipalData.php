<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

/**
 * Dados do município Amélia Rodrigues/BA para o setup municipal.
 */
final class AmeliaRodriguesBaMunicipalData
{
    public const NOME_INSTITUICAO = 'SECRETARIA MUNICIPAL DE EDUCAÇÃO DE AMÉLIA RODRIGUES';

    public const ORGAO_REGIONAL = 'SME';

    public const CIDADE = 'Amélia Rodrigues';

    public const UF = 'BA';

    /** CEP padrão municipal (CSV das escolas). */
    public const CEP = 44230000;

    /** IBGE Amélia Rodrigues/BA (tabela `cities`). */
    public const IBGE_MUNICIPIO = '2901106';

    public const NOME_PREFEITO = 'JOÃO MANOEL BAHIA MENEZES';

    public const NOME_SECRETARIA_EDUCACAO = 'ARINE LORENA DA SILVA MIRANDA';

    public const ATO_SECRETARIA = 'Em anexo Portaria 074/2026 (para constar nos históricos)';

    public const MEDIA_APROVACAO = 5.0;

    /** Máx. 50 caracteres (coluna legada `modules.regra_avaliacao.nome`). */
    public const NOME_REGRA_AVALIACAO = 'Amelia Rodrigues/BA: média 5,0 3 unid letivas';

    /** Ano letivo em andamento (matrícula nova / turmas vigentes). */
    public const ANO_VIGENTE = 2026;

    /** Ano letivo para aplicar o calendário oficial de trimestres. */
    public const ANO_TRIMESTRES = self::ANO_VIGENTE;

    /** Anos letivos garantidos na continuidade (encerramento + realinhamento de matrículas). */
    public const ANOS_LETIVOS_CONTINUIDADE = [2024, 2025, self::ANO_VIGENTE];

    /**
     * Anos removidos da operação (vácuo letivo): sem ano escolar ativo, turmas nem matrículas.
     * A rede encerra 2024 e opera diretamente em {@see ANO_VIGENTE}.
     *
     * @var list<int>
     */
    public const ANOS_LETIVOS_VAZIOS = [2025];

    /** Anos letivos do curso Atividades Complementares (turmas multisseriadas). */
    public const ANOS_ATIVIDADES_COMPLEMENTARES = [self::ANO_VIGENTE];

    /** @deprecated Use {@see ANOS_ATIVIDADES_COMPLEMENTARES} */
    public const ANOS_ATIVIDADES_COMPLEMENTARES_EF = self::ANOS_ATIVIDADES_COMPLEMENTARES;

    /**
     * Anos letivos para vínculos escola–curso/série (AEE, EF/AC, infantil) na preparação pedagógica.
     *
     * @return list<int>
     */
    public static function anosPreparacaoPedagogica(): array
    {
        $anos = array_values(array_unique(array_merge(
            self::ANOS_ATIVIDADES_COMPLEMENTARES_EF,
            [self::ANO_VIGENTE],
        )));

        return array_values(array_diff($anos, self::ANOS_LETIVOS_VAZIOS));
    }

    /**
     * Atividades complementares (curso dedicado, turma multisseriada): ver
     * {@see AmeliaRodriguesBaAtividadesComplementaresFundamentalData}.
     */

    /**
     * Texto normativo da estrutura pedagógica (rodapé institucional / históricos).
     */
    public const TEXTO_ESTRUTURA_PEDAGOGICA = <<<'TXT'
Educação Infantil: avaliação qualitativa (diagnóstico e desenvolvimento integral; registros no cotidiano). Critério de aprovação: acompanhamento e registro (portfólio, fichas, diário); sem caráter de retenção. Média numérica não se aplica. Períodos: 3 unidades para acompanhamento pedagógico. Recuperação contínua.
Anos Iniciais, Anos Finais e EJA: avaliação qualitativa (diagnóstica e processual) e quantitativa (pontuações numéricas). Critério: avaliação contínua e cumulativa; para estudantes com deficiência, progresso em relação às metas da especificidade. Média mínima 5,0 em cada uma das três unidades (pontuação máxima 10 por unidade). Períodos: 3 unidades letivas (trimestres). Recuperação: fim de cada período e contínua; mínimo de três instrumentos avaliativos por unidade letiva.
TXT;

    /**
     * @return list<array{seq:int,start:string,end:string,days:int}>
     */
    public static function periodosTrimestres(): array
    {
        return [
            ['seq' => 1, 'start' => '2026-02-09', 'end' => '2026-05-22', 'days' => 68],
            ['seq' => 2, 'start' => '2026-05-25', 'end' => '2026-09-11', 'days' => 68],
            ['seq' => 3, 'start' => '2026-09-14', 'end' => '2026-12-18', 'days' => 64],
        ];
    }
}
