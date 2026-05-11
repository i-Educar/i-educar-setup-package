<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\JaguaripeBa;

/**
 * Dados do município Jaguaripe/BA para o setup municipal.
 *
 * Estrutura pedagógica informada pela SME:
 * - Avaliação **mista**: numérica (média 5,0) para Fundamental II; conceitual para
 *   Educação Infantil, Ciclo de Alfabetização (1º ao 3º ano) e EJA.
 * - 3 trimestres com recuperação paralela ao final de cada semestre e recuperação final.
 */
final class JaguaripeBaMunicipalData
{
    public const NOME_INSTITUICAO = 'Secretaria Municipal da Educação';

    public const ORGAO_REGIONAL = 'SME';

    public const CIDADE = 'Jaguaripe';

    public const UF = 'BA';

    public const CEP = 44457000;

    public const NOME_PREFEITO = 'Fábio Nonato Barbosa';

    public const NOME_SECRETARIA_EDUCACAO = 'Ivonei de Oliveira dos Santos';

    public const ATO_SECRETARIA = 'Portaria nº 03 de 02 de janeiro de 2025';

    public const MEDIA_APROVACAO = 5.0;

    public const FREQUENCIA_MINIMA_PERCENTUAL = 75.0;

    /** Máx. 50 caracteres (coluna legada `modules.regra_avaliacao.nome`). */
    public const NOME_REGRA_AVALIACAO = 'Jaguaripe/BA: mista 5,0 75% 3tri rec';

    /** Tabela de conceitos para Ed. Infantil, Ciclo Alfabetização e resultado parcial EJA. */
    public const NOME_TABELA_CONCEITOS = 'Jaguaripe/BA — Conceitos (IC/EC/C)';

    public const PERIODOS_AVALIATIVOS = '3 trimestres';

    public const REGIME_RECUPERACAO = 'Recuperação paralela ao final de cada semestre e recuperação final';

    public const FORMA_AVALIATIVA = 'Mista (numérica + conceitual)';

    public const CRITERIO_APROVACAO = 'Média final mínima 5,0 (numérica) ou conceito C/PC (conceitual) e frequência mínima de 75%';
}
