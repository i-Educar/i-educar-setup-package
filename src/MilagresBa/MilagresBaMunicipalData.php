<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\MilagresBa;

/**
 * Dados do município Milagres/BA para o setup municipal.
 */
final class MilagresBaMunicipalData
{
    public const NOME_INSTITUICAO = 'Secretaria Municipal de Educação e Cultura';

    public const ORGAO_REGIONAL = 'SMEC';

    public const CIDADE = 'Milagres';

    public const UF = 'BA';

    /** CEP padrão municipal (faixa 45315-000; CSV das escolas). */
    public const CEP = 45315000;

    /** IBGE Milagres/BA (tabela `cities`). */
    public const IBGE_MUNICIPIO = '2921302';

    public const NOME_PREFEITO = 'Marcos Queiroz Ribeiro';

    public const NOME_SECRETARIA_EDUCACAO = 'Roberta Carvalho Oliveira Sampaio';

    public const ATO_SECRETARIA = 'Decreto nº 004, de 01 de janeiro de 2025';

    public const MEDIA_APROVACAO = 5.0;

    public const FREQUENCIA_MINIMA_PERCENTUAL = 75.0;

    /** Máx. 50 caracteres (coluna legada `modules.regra_avaliacao.nome`). */
    public const NOME_REGRA_AVALIACAO = 'Milagres/BA: mista 5,0 3 tri rec. fim ano';

    /** Tabela de conceitos (nota mista numérica + conceitual). */
    public const NOME_TABELA_CONCEITOS = 'Milagres/BA — Conceitos (IC/EC/C)';

    /** Ano letivo para aplicar o calendário oficial de trimestres. */
    public const ANO_TRIMESTRES = 2026;

    /**
     * Normas pedagógicas informadas pela rede (rodapé / históricos).
     */
    public const TEXTO_NORMAS_PEDAGOGICAS = <<<'TXT'
Forma avaliativa: mista (componentes qualitativos e nota numérica). Critérios de aprovação: pareceres descritivos, frequência escolar, participação em atividades em sala de aula, realização e apresentação de trabalhos escolares e realização de exames ao final de cada trimestre. Média mínima de aproveitamento: 5,0. Períodos avaliativos: 3 trimestres. Regime de recuperação: concentração no final do ano letivo (sem recuperação paralela por trimestre no i-Educar).
TXT;

    /**
     * @return list<array{seq:int,start:string,end:string,days:int}>
     */
    public static function periodosTrimestres(): array
    {
        return [
            ['seq' => 1, 'start' => '2026-03-04', 'end' => '2026-06-03', 'days' => 67],
            ['seq' => 2, 'start' => '2026-06-05', 'end' => '2026-09-11', 'days' => 66],
            ['seq' => 3, 'start' => '2026-09-14', 'end' => '2026-12-15', 'days' => 67],
        ];
    }
}
