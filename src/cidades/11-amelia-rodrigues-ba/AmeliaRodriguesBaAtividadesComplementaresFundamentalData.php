<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresInepCodigos;

/**
 * Atividades complementares (Educacenso) — Ensino Fundamental — Amélia Rodrigues/BA.
 *
 * Política da rede (4 componentes por turma EF com escolarização + AC):
 * - Acompanhamento pedagógico: Linguagens {@see AC_LINGUAGEM} (obrigatório)
 * - Acompanhamento pedagógico: Matemática {@see AC_MATEMATICA} (obrigatório)
 * - Uma atividade de Cultura/Artes (categoria 11xxx–19xxx — escola escolhe)
 * - Uma atividade de Esporte e Lazer (categoria 21xxx–22xxx — escola escolhe)
 *
 * Códigos conforme {@see ieducar/intranet/educacenso_json/atividades_complementares.json}.
 */
final class AmeliaRodriguesBaAtividadesComplementaresFundamentalData
{
    /** Acompanhamento pedagógico: Linguagens (INEP: 31016 - Linguagens). */
    public const AC_LINGUAGEM = 31016;

    /** Acompanhamento pedagógico: Matemática (INEP: 31001 - Matemática). */
    public const AC_MATEMATICA = 31001;

    public const ROTULO_LINGUAGEM = '31016 - Linguagens';

    public const ROTULO_MATEMATICA = '31001 - Matemática';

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
     * Códigos INEP válidos para o componente flexível Artes (Cultura, Artes e Educação Patrimonial).
     *
     * @return list<int>
     */
    public static function catalogoArtesInep(): array
    {
        return [
            11002, // Canto coral
            11006, // Banda
            11011, // Iniciação musical
            12003, // Desenho
            12007, // Pintura
            12010, // Fotografia
            14001, // Teatro
            14002, // Danças
            15001, // Capoeira (patrimônio/cultura — não é esporte)
            19999, // Outra categoria de Cultura, Artes e Educação Patrimonial
        ];
    }

    /**
     * Códigos INEP válidos para o componente flexível Esportes (Esporte e Lazer / Recreação).
     *
     * @return list<int>
     */
    public static function catalogoEsportesInep(): array
    {
        return [
            21001, // Recreação (Brinquedoteca e Jogos)
            22011, // Atletismo
            22018, // Futebol
            22019, // Futsal
            22021, // Handebol
            22028, // Voleibol
            29999, // Outra categoria de Esporte e Lazer
        ];
    }

    /**
     * Atividades flexíveis por escola (opcional para seed em lote de turmas já existentes).
     *
     * Na preparação pedagógica a escola **escolhe** Artes e Esportes ao cadastrar cada turma EF;
     * o mapa abaixo só é necessário para `ieducar:atividades-complementares-ef --apenas-turmas`
     * gravar as 4 AC automaticamente em turmas já criadas.
     *
     * Chave: `cod_escola`. Valores validados em {@see AtividadesComplementaresInepCodigos::montarConjuntoRede()}.
     *
     * @return array<int, array{artes?: int, esportes?: int}>
     */
    public static function atividadesFlexiveisPorEscola(): array
    {
        return [];
    }

    /**
     * Valida mapa flexível da escola antes de aplicar na turma.
     *
     * @param  array{artes?: int, esportes?: int}  $flex
     */
    public static function validarFlexiveisEscola(array $flex, int $codEscola): void
    {
        if (isset($flex['artes']) && !AtividadesComplementaresInepCodigos::validarFlexivel((int) $flex['artes'], 'artes')) {
            throw new \InvalidArgumentException(sprintf(
                'Escola %d: código de Artes %d inválido para o Educacenso.',
                $codEscola,
                (int) $flex['artes']
            ));
        }

        if (isset($flex['esportes']) && !AtividadesComplementaresInepCodigos::validarFlexivel((int) $flex['esportes'], 'esporte')) {
            throw new \InvalidArgumentException(sprintf(
                'Escola %d: código de Esportes %d inválido para o Educacenso.',
                $codEscola,
                (int) $flex['esportes']
            ));
        }
    }

    /**
     * Conjunto alvo INEP para uma turma EF da rede (sem códigos legados ou de outras categorias).
     *
     * @param  array{artes?: int, esportes?: int}  $flex
     * @return list<int>
     */
    public static function conjuntoInepTurma(array $flex = []): array
    {
        return AtividadesComplementaresInepCodigos::montarConjuntoRede(
            self::atividadesObrigatoriasRede(),
            isset($flex['artes']) ? (int) $flex['artes'] : null,
            isset($flex['esportes']) ? (int) $flex['esportes'] : null,
        );
    }
}
