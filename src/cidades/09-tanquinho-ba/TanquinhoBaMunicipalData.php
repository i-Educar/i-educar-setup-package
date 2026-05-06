<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\TanquinhoBa;

/**
 * Dados do município Tanquinho/BA para o setup municipal.
 */
final class TanquinhoBaMunicipalData
{
    public const NOME_INSTITUICAO = 'SECRETARIA MUNICIPAL DE EDUCAÇÃO E ESPORTE';

    /** Texto curto do órgão regional no cadastro legado (varchar curto). */
    public const ORGAO_REGIONAL = 'SMEE';

    public const CIDADE = 'Tanquinho';

    public const UF = 'BA';

    /** CEP padrão municipal (CSV das escolas). */
    public const CEP = 44160000;

    /** IBGE Tanquinho/BA (tabela `cities`). */
    public const IBGE_MUNICIPIO = '2931103';

    public const NOME_PREFEITO = 'JOSÉ LUIZ DOS SANTOS REIS';

    public const NOME_SECRETARIA_EDUCACAO = 'JOILDO SILVA DE JESUS';

    public const ATO_SECRETARIA = 'DECRETO Nº 286/2025';

    public const MEDIA_APROVACAO = 5.0;

    /** Máx. 50 caracteres (coluna legada `modules.regra_avaliacao.nome`). */
    public const NOME_REGRA_AVALIACAO = 'Rede municipal Tanquinho/BA (nota/média)';

    /** Ano letivo para aplicar o calendário oficial de trimestres. */
    public const ANO_TRIMESTRES = 2026;

    /**
     * @return list<array{seq:int,start:string,end:string,days:int}>
     */
    public static function periodosTrimestres(): array
    {
        // OBS: o II trimestre foi informado com 2025; interpretamos como 2026.
        return [
            ['seq' => 1, 'start' => '2026-02-05', 'end' => '2026-05-20', 'days' => 67],
            ['seq' => 2, 'start' => '2026-05-21', 'end' => '2026-09-03', 'days' => 66],
            ['seq' => 3, 'start' => '2026-09-04', 'end' => '2026-12-16', 'days' => 67],
        ];
    }
}

