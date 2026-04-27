<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\CentralBa;

/**
 * Dados do município Central/BA para o setup municipal.
 */
final class CentralBaMunicipalData
{
    public const NOME_INSTITUICAO = 'Prefeitura Municipal de Central';

    /** Texto curto do órgão regional no cadastro legado (varchar curto). */
    public const ORGAO_REGIONAL = 'SMED';

    public const CIDADE = 'Central';

    public const UF = 'BA';

    /** CEP padrão municipal (CSV das escolas). */
    public const CEP = 44940000;

    /** IBGE Central/BA (tabela cities). */
    public const IBGE_MUNICIPIO = '2907608';

    public const MEDIA_APROVACAO = 5.0;

    public const FREQUENCIA_MINIMA_PERCENTUAL = 75.0;

    /** Máx. 50 caracteres (coluna legada `modules.regra_avaliacao.nome`). */
    public const NOME_REGRA_AVALIACAO = 'Rede municipal Central/BA (nota, média, freq.)';

    public const RODAPE_SECRETARIA = 'Secretaria Municipal de Educação';
}
