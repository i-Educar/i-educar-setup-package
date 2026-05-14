<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\MunizFerreiraBa;

/**
 * Dados do município Muniz Ferreira/BA para o setup municipal (rascunho — completar com a SME).
 */
final class MunizFerreiraBaMunicipalData
{
    /** Completar com o nome oficial exato da secretaria. */
    public const NOME_INSTITUICAO = 'SECRETARIA MUNICIPAL DE EDUCAÇÃO DE MUNIZ FERREIRA';

    public const ORGAO_REGIONAL = 'SME';

    public const CIDADE = 'Muniz Ferreira';

    public const UF = 'BA';

    /** CEP padrão municipal (faixa 45425-000; ajustar se a SME indicar outro). */
    public const CEP = 45425000;

    /** IBGE Muniz Ferreira/BA (tabela `cities`; ver `database/csvs/cities.csv`). */
    public const IBGE_MUNICIPIO = '2922201';

    /** Substituir pelos nomes e ato oficiais quando a SME enviar. */
    public const NOME_PREFEITO = '(A definir — SME Muniz Ferreira/BA)';

    public const NOME_SECRETARIA_EDUCACAO = '(A definir — SME Muniz Ferreira/BA)';

    public const ATO_SECRETARIA = '(A definir — SME Muniz Ferreira/BA)';

    public const MEDIA_APROVACAO = 5.0;

    /** Máx. 50 caracteres (coluna legada `modules.regra_avaliacao.nome`). */
    public const NOME_REGRA_AVALIACAO = 'Muniz Ferreira/BA: rascunho 5,0 3 tri';

    /** Ano letivo usado em `periodosTrimestres()` e no calendário escolar municipal. */
    public const ANO_TRIMESTRES = 2026;

    /**
     * Texto provisório para o rodapé até haver normas pedagógicas oficiais.
     */
    public const TEXTO_RODAPE_RASCUNHO = <<<'TXT'
Perfil municipal em elaboração: substituir placeholders de prefeito(a), secretário(a) e ato/portaria; informar calendário oficial (início/fim e dias letivos por trimestre) e regras de avaliação na classe MunizFerreiraBaMunicipalData e no seeder, conforme orientação da SME.
TXT;

    /**
     * Trimestres provisórios (espelho genérico) até a SME informar o calendário oficial.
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
