<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Catálogo unificado de metadados de séries (idade, Educacenso, carga) por nome.
 */
final class SerieMetadadosCatalogo
{
    /**
     * @return array<string, mixed>|null
     */
    public static function resolver(string $nomeSerie, ?string $padraoInfantil = null): ?array
    {
        $nome = trim($nomeSerie);

        $infantil = EducacaoInfantilDefinicoes::metadadosPorNomeSerie($nome, $padraoInfantil);
        if ($infantil !== null) {
            return $infantil;
        }

        foreach (CursosBnccMetadados::seriesEnsinoFundamental() as $def) {
            if ($def['nm_serie'] === $nome) {
                return $def;
            }
        }

        foreach (CursosBnccMetadados::seriesEnsinoMedio() as $def) {
            if ($def['nm_serie'] === $nome) {
                return $def;
            }
        }

        if (preg_match('/^(\d+)º\s*ano$/u', $nome, $m)) {
            $ano = (int) $m[1];

            return self::resolver($ano.'º ano', $padraoInfantil);
        }

        return null;
    }
}
