<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

/**
 * Atividades complementares (Educacenso) — Ensino Fundamental — Amélia Rodrigues/BA.
 *
 * Códigos conforme {@see ieducar/intranet/educacenso_json/atividades_complementares.json}.
 */
final class AmeliaRodriguesBaAtividadesComplementaresFundamentalData
{
    /** Acompanhamento pedagógico: Linguagem (obrigatório em toda a rede). */
    public const AC_LINGUAGEM = 31016;

    /** Acompanhamento pedagógico: Matemática (obrigatório em toda a rede). */
    public const AC_MATEMATICA = 31001;

    /**
     * Obrigatórias em todas as turmas regulares do Ensino Fundamental.
     *
     * @return list<int>
     */
    public static function atividadesObrigatoriasRede(): array
    {
        return [
            self::AC_LINGUAGEM,
            self::AC_MATEMATICA,
        ];
    }

    /**
     * Exemplos de códigos INEP para Artes (escola escolhe uma ou mais, até completar 4 AC na turma).
     *
     * @return list<int>
     */
    public static function catalogoArtesInep(): array
    {
        return [
            12003, // Desenho
            12007, // Pintura
            12002, // Banda
            11006, // Banda (música)
            12010, // Fotografia
            14002, // Danças
            19999, // Outra categoria de Cultura, Artes e Educação Patrimonial
        ];
    }

    /**
     * Exemplos de códigos INEP para Esportes (escola escolhe uma ou mais).
     *
     * @return list<int>
     */
    public static function catalogoEsportesInep(): array
    {
        return [
            22018, // Futebol
            22019, // Futsal
            22021, // Handebol
            22028, // Voleibol
            22011, // Atletismo
            15001, // Capoeira
            29999, // Outra categoria de Esporte e Lazer
        ];
    }

    /**
     * Atividades flexíveis por escola (preencher quando a SME definir).
     *
     * Chave: `cod_escola`. Valores: códigos INEP de uma atividade de Artes e uma de Esportes.
     *
     * @return array<int, array{artes?: int, esportes?: int}>
     */
    public static function atividadesFlexiveisPorEscola(): array
    {
        return [
            // Exemplo:
            // 42 => ['artes' => 12003, 'esportes' => 22018],
        ];
    }
}
