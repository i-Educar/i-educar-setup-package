<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresInepCodigos;
use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresPreparacaoService;

/**
 * Atividades complementares — Amélia Rodrigues/BA (grade curricular municipal).
 *
 * Modelo: **curso dedicado** «Atividades Complementares», turmas **multisseriadas** por faixa etária,
 * tipo de atendimento **somente** Atividade complementar (4), horários e dias definidos pela escola.
 * Matrícula AC é **separada** da escolarização regular (EF).
 *
 * Por turma AC (4 componentes INEP):
 * - 31016 Linguagens e 31001 Matemática (obrigatórias na rede)
 * - 1 Artes + 1 Esportes (escola escolhe no cadastro; catálogo abaixo)
 */
final class AmeliaRodriguesBaAtividadesComplementaresFundamentalData
{
    public const CURSO_NOME = AtividadesComplementaresPreparacaoService::CURSO_NOME;

    /** Acompanhamento pedagógico: Linguagens (INEP: 31016). */
    public const AC_LINGUAGEM = 31016;

    /** Acompanhamento pedagógico: Matemática (INEP: 31001). */
    public const AC_MATEMATICA = 31001;

    public const ROTULO_LINGUAGEM = '31016 - Linguagens';

    public const ROTULO_MATEMATICA = '31001 - Matemática';

    /**
     * Faixas etárias do curso AC (séries para turma multisseriada — grade curricular municipal).
     *
     * @return list<array{nm_serie: string, etapa_curso: int}>
     */
    public static function faixasEtarias(): array
    {
        return [
            ['nm_serie' => 'Educação Infantil', 'etapa_curso' => 1],
            ['nm_serie' => 'Anos iniciais', 'etapa_curso' => 2],
            ['nm_serie' => 'Anos finais', 'etapa_curso' => 3],
        ];
    }

    /**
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
     * @return list<int>
     */
    public static function catalogoArtesInep(): array
    {
        return [
            11002, 11006, 11011, 12003, 12007, 12010, 14001, 14002, 15001, 19999,
        ];
    }

    /**
     * @return list<int>
     */
    public static function catalogoEsportesInep(): array
    {
        return [
            21001, 22011, 22018, 22019, 22021, 22028, 29999,
        ];
    }

    /**
     * @return array<int, array{artes?: int, esportes?: int}>
     */
    public static function atividadesFlexiveisPorEscola(): array
    {
        return [];
    }

    /**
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
