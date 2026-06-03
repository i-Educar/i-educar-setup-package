<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Catálogo e sanitização de códigos INEP de atividades complementares (Educacenso reg. 20).
 *
 * Fonte: {@see ieducar/intranet/educacenso_json/atividades_complementares.json}
 */
final class AtividadesComplementaresInepCodigos
{
    /** Códigos descontinuados → código vigente no JSON do Educacenso. */
    private const SUBSTITUICOES_LEGADO = [
        31002 => 31016, // Linguagens (antigo código substituído na migração do core)
    ];

    /** @var array<int, string>|null codigo => descrição */
    private static ?array $catalogo = null;

    /**
     * @return array<int, string>
     */
    public static function catalogo(): array
    {
        if (self::$catalogo !== null) {
            return self::$catalogo;
        }

        $path = base_path('ieducar/intranet/educacenso_json/atividades_complementares.json');
        if (!is_readable($path)) {
            self::$catalogo = [];

            return self::$catalogo;
        }

        $json = json_decode((string) file_get_contents($path), true);
        if (!is_array($json)) {
            self::$catalogo = [];

            return self::$catalogo;
        }

        $catalogo = [];
        foreach ($json as $chave => $rotulo) {
            $cod = (int) $chave;
            $catalogo[$cod] = is_string($rotulo) ? $rotulo : (string) $cod;
        }

        self::$catalogo = $catalogo;

        return self::$catalogo;
    }

    public static function existeNoCatalogo(int $codigo): bool
    {
        return isset(self::catalogo()[self::normalizar($codigo)]);
    }

    public static function normalizar(int $codigo): int
    {
        return self::SUBSTITUICOES_LEGADO[$codigo] ?? $codigo;
    }

    /**
     * @param  list<int>  $codigos
     * @return list<int>
     */
    public static function sanitizar(array $codigos): array
    {
        $validos = [];
        foreach ($codigos as $codigo) {
            $cod = self::normalizar((int) $codigo);
            if (self::existeNoCatalogo($cod)) {
                $validos[] = $cod;
            }
        }

        $validos = array_values(array_unique($validos));
        sort($validos);

        return $validos;
    }

    /**
     * Verifica se o array gravado na turma difere do conjunto alvo (códigos legados, inválidos ou ordem).
     *
     * Ex.: banco com 31002 não regrava se comparar só o sanitizado — aqui detecta a diferença literal.
     *
     * @param  list<int>  $gravadoEmBanco
     * @param  list<int>  $alvo
     */
    public static function registroPrecisaRegravacao(array $gravadoEmBanco, array $alvo): bool
    {
        $bruto = array_values(array_unique(array_map('intval', $gravadoEmBanco)));
        $sanitizadoBruto = self::sanitizar($bruto);
        $alvoSanitizado = self::sanitizar($alvo);

        if ($alvoSanitizado !== $sanitizadoBruto) {
            return true;
        }

        $brutoOrdenado = $bruto;
        sort($brutoOrdenado);

        return $brutoOrdenado !== $sanitizadoBruto;
    }

    /**
     * Grupo INEP para escolha de Artes ou Esporte na política municipal (4 AC).
     */
    public static function grupo(int $codigo): string
    {
        $cod = self::normalizar($codigo);

        if ($cod >= 31001 && $cod <= 31999) {
            return 'pedagogico';
        }

        if ($cod >= 22001 && $cod <= 22999) {
            return 'esporte';
        }

        if ($cod >= 21001 && $cod <= 21099) {
            return 'esporte';
        }

        if ($cod >= 11001 && $cod <= 19999) {
            return 'artes';
        }

        return 'outro';
    }

    public static function validarFlexivel(int $codigo, string $tipoEsperado): bool
    {
        if (!self::existeNoCatalogo($codigo)) {
            return false;
        }

        return self::grupo($codigo) === $tipoEsperado;
    }

    /**
     * @param  list<int>  $obrigatorias
     * @return list<int>
     */
    public static function montarConjuntoRede(
        array $obrigatorias,
        ?int $artes,
        ?int $esportes,
    ): array {
        $conjunto = self::sanitizar($obrigatorias);

        if ($artes !== null) {
            if (!self::validarFlexivel($artes, 'artes')) {
                throw new \InvalidArgumentException(sprintf(
                    'Código INEP %d não é atividade de Cultura/Artes no catálogo Educacenso.',
                    $artes
                ));
            }
            $conjunto[] = self::normalizar($artes);
        }

        if ($esportes !== null) {
            if (!self::validarFlexivel($esportes, 'esporte')) {
                throw new \InvalidArgumentException(sprintf(
                    'Código INEP %d não é atividade de Esporte e Lazer no catálogo Educacenso.',
                    $esportes
                ));
            }
            $conjunto[] = self::normalizar($esportes);
        }

        $conjunto = array_values(array_unique($conjunto));
        sort($conjunto);

        if (count($conjunto) > 6) {
            throw new \InvalidArgumentException('Máximo de 6 atividades complementares por turma (Educacenso).');
        }

        return $conjunto;
    }
}
