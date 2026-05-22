<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\TaperoaBa;

/**
 * Dados do município Taperoá/BA para o setup municipal.
 *
 * Estrutura pedagógica (normas municipais):
 * - Avaliação mista: conceitos no 1º e 2º ano do EF (sem retenção); numérica 0–10 do 2º ano em diante.
 * - Média mínima 5,0 ao final das três unidades letivas.
 * - 3 unidades letivas (trimestres); recuperação ao fim de cada período.
 */
final class TaperoaBaMunicipalData
{
    public const NOME_INSTITUICAO = 'Secretaria Municipal de Educação';

    public const ORGAO_REGIONAL = 'SME';

    public const CIDADE = 'Taperoá';

    public const UF = 'BA';

    /** CEP padrão municipal (faixa do CSV). */
    public const CEP = 45430000;

    /** IBGE Taperoá/BA (tabela `cities`). */
    public const IBGE_MUNICIPIO = '2931202';

    public const NOME_PREFEITO = 'Christianne Mary Pereira Guimarães';

    public const NOME_SECRETARIA_EDUCACAO = 'Claudete da Silva Lisboa Martins';

    public const ATO_SECRETARIA = 'Portaria 006/2025';

    public const MEDIA_APROVACAO = 5.0;

    public const FREQUENCIA_MINIMA_PERCENTUAL = 75.0;

    /** Máx. 50 caracteres (coluna legada `modules.regra_avaliacao.nome`). */
    public const NOME_REGRA_AVALIACAO = 'Taperoá/BA: mista 5,0 3 unid rec';

    public const NOME_TABELA_CONCEITOS = 'Taperoá/BA — Objetivos (I/AM/AE/AP/AS)';

    /**
     * Faixas I/AM/AE/AP/AS (Art. 27). descricao ≤ 50 caracteres ({@see modules.tabela_arredondamento_valor}).
     *
     * @return list<array{nome: string, descricao: string, min: float, max: float}>
     */
    public static function conceitosArt27(): array
    {
        return [
            ['nome' => 'I', 'descricao' => 'Insuficiente — não atingiu obj. essenciais (0-2)', 'min' => 0.0, 'max' => 2.0],
            ['nome' => 'AM', 'descricao' => 'Alcance mínimo — parte dos objetivos (2,5-4,5)', 'min' => 2.5, 'max' => 4.5],
            ['nome' => 'AE', 'descricao' => 'Atingiu objetivos essenciais (5,0 a 6,5)', 'min' => 5.0, 'max' => 6.5],
            ['nome' => 'AP', 'descricao' => 'Atingiu a maioria dos objetivos (7,0 a 8,5)', 'min' => 7.0, 'max' => 8.5],
            ['nome' => 'AS', 'descricao' => 'Atingiu plenamente os objetivos (9,0 a 10)', 'min' => 9.0, 'max' => 10.0],
        ];
    }

    public const ANO_TRIMESTRES = 2026;

    public const FORMA_AVALIATIVA = 'Mista (qualitativa e quantitativa)';

    public const CRITERIO_APROVACAO = 'Média aritmética mínima 5,0 nas três unidades (EF) ou conceitos (1º–2º ano); frequência mínima 75%';

    public const PERIODOS_AVALIATIVOS = '3 unidades letivas (trimestres)';

    public const REGIME_RECUPERACAO = 'Recuperação ao fim de cada unidade letiva';

    /**
     * Normas resumidas (rodapé institucional / históricos).
     */
    public const TEXTO_ESTRUTURA_PEDAGOGICA = <<<'TXT'
Educação Infantil e 1º–2º ano do Ensino Fundamental: avaliação por conceitos (processual e formativa), sem retenção escolar. Do 2º ano do EF: escala numérica 0 a 10; aprovado com média aritmética mínima 5,0 ao final das três unidades letivas. Avaliação composta por atividades em sala, extraclasses, avaliações escritas/orais, trabalhos, autoavaliação e demais previstas no PPP. Equivalência nota–objetivos (Art. 27): I (0–2,0), AM (2,5–4,5), AE (5,0–6,5), AP (7,0–8,5), AS (9,0–10,0). Recuperação ao término de cada unidade letiva. Modalidades da rede: EJA (5 eixos), Educação Especial, Educação Escolar Quilombola e Educação do Campo.
TXT;

    /**
     * Rodapé HTML (cidade em negrito + prefeito + secretário/ato).
     */
    public static function rodapeInstitucionalHtml(): string
    {
        $cabecalho = implode('<br>', [
            '<strong>'.self::CIDADE.'</strong>',
            'Prefeito(a): '.self::NOME_PREFEITO,
            'Secretário(a) de Educação: '.self::NOME_SECRETARIA_EDUCACAO.' ('.self::ATO_SECRETARIA.')',
        ]);

        return $cabecalho."\n\n".trim(self::TEXTO_ESTRUTURA_PEDAGOGICA);
    }

    /**
     * Trimestres (unidades letivas) — ajustar datas quando a SME publicar o calendário oficial.
     *
     * @return list<array{seq:int,start:string,end:string,days:int}>
     */
    public static function periodosTrimestres(): array
    {
        return [
            ['seq' => 1, 'start' => '2026-02-10', 'end' => '2026-05-22', 'days' => 68],
            ['seq' => 2, 'start' => '2026-05-25', 'end' => '2026-09-11', 'days' => 68],
            ['seq' => 3, 'start' => '2026-09-14', 'end' => '2026-12-18', 'days' => 64],
        ];
    }
}
