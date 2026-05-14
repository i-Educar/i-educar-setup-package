<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\MunizFerreiraBa;

/**
 * Dados do município Muniz Ferreira/BA para o setup municipal.
 */
final class MunizFerreiraBaMunicipalData
{
    /** Nome oficial no cabeçalho dos documentos. */
    public const NOME_INSTITUICAO = 'SECRETARIA MUNICIPAL DE EDUCAÇÃO E CULTURA';

    /**
     * Código do órgão regional de ensino (Educacenso), gravado em `pmieducar.instituicao.orgao_regional`.
     * Deve existir em `modules.educacenso_orgao_regional` para a UF {@see UF} (ex.: BA → "00012").
     * Mantido como null para o setup não gravar valor inválido — a tela legada de instituição só lista códigos oficiais.
     */
    public const ORGAO_REGIONAL_EDUCACENSO = null;

    public const CIDADE = 'Muniz Ferreira';

    public const UF = 'BA';

    /** CEP padrão municipal (faixa 45425-000). */
    public const CEP = 45425000;

    /** IBGE Muniz Ferreira/BA (tabela `cities`). */
    public const IBGE_MUNICIPIO = '2922201';

    public const NOME_PREFEITO = 'Gileno Pereira dos Santos';

    public const NOME_SECRETARIA_EDUCACAO = 'Aliane Souza Santos de Araujo';

    /** Ato formal da secretária — completar com número/data oficiais quando expedidos. */
    public const ATO_SECRETARIA = 'Portarias e nomeações da SME — consultar expediente municipal.';

    public const MEDIA_APROVACAO = 6.0;

    public const FREQUENCIA_MINIMA_PERCENTUAL = 75.0;

    /** Máx. 50 caracteres (coluna legada `modules.regra_avaliacao.nome`). */
    public const NOME_REGRA_AVALIACAO = 'Muniz Ferreira/BA: 6,0 3 tri prog. cont. rec. fim';

    /** Ano letivo usado em `periodosTrimestres()` e no calendário escolar municipal. */
    public const ANO_TRIMESTRES = 2026;

    /**
     * Normas pedagógicas e critérios informados pela rede (rodapé / documentos).
     */
    public const TEXTO_NORMAS_PEDAGOGICAS = <<<'TXT'
A avaliação no município de Muniz Ferreira utiliza avaliação de forma qualitativa para o segmento da Educação Infantil e qualitativa/quantitativa para o Ensino Fundamental (anos iniciais e finais). A avaliação é um processo contínuo de monitoramento, acompanhado por instrumentos pedagógicos de acordo com as especificidades de cada segmento. Para lograr aprovação o aluno tem o embasamento legal de progressão continuada de acordo com a faixa etária do segmento; na dimensão quantitativa o aluno precisa acumular mínimo de 18 pontos ao longo das unidades letivas, em cada componente curricular, sendo discutido e acompanhado em conselho de classe participativo e deliberativo após o término de cada unidade letiva, considerando rendimento, frequência, participação e outros aspectos pedagógicos. Média mínima numérica de aproveitamento: 6,0. Os períodos avaliativos são divididos em três trimestres (três unidades letivas). A recuperação ocorre no final do ano letivo; ao longo do ano é feito acompanhamento e monitoramento do processo de aprendizagem por meio de avaliações formativas contínuas e outros instrumentos de acompanhamento pedagógico.
TXT;

    /**
     * Trimestres (unidades letivas) — ajustar datas oficiais quando a SME publicar o calendário.
     *
     * @return list<array{seq:int,start:string,end:string,days:int}>
     */
    public static function periodosTrimestres(): array
    {
        return [
            ['seq' => 1, 'start' => '2026-02-10', 'end' => '2026-05-20', 'days' => 66],
            ['seq' => 2, 'start' => '2026-05-21', 'end' => '2026-09-03', 'days' => 66],
            ['seq' => 3, 'start' => '2026-09-04', 'end' => '2026-12-18', 'days' => 67],
        ];
    }
}
