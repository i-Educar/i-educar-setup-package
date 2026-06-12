<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Catálogo unificado de metadados de séries (idade, Educacenso, carga) por nome.
 *
 * «subetapa» nos catálogos internos é sempre convertida para {@see LegacyGrade}::descricao na gravação.
 */
final class SerieMetadadosCatalogo
{
    /**
     * Colunas graváveis em pmieducar.serie a partir dos catálogos BNCC/setup.
     *
     * @var list<string>
     */
    private const COLUNAS_SERIE = [
        'etapa_curso',
        'etapa_educacenso',
        'descricao',
        'concluinte',
        'carga_horaria',
        'dias_letivos',
        'idade_inicial',
        'idade_final',
        'idade_ideal',
        'alerta_faixa_etaria',
        'bloquear_matricula_faixa_etaria',
    ];

    /**
     * @param  array<string, mixed>  $def  Definição do catálogo (pode conter subetapa, nm_serie, etc.).
     * @return array<string, mixed>
     */
    public static function atributosGravacaoSerie(array $def): array
    {
        $payload = array_merge([
            'carga_horaria' => EducacaoInfantilDefinicoes::CARGA_HORARIA,
            'dias_letivos' => EducacaoInfantilDefinicoes::DIAS_LETIVOS,
        ], $def);

        if (isset($payload['subetapa'])) {
            $payload['descricao'] = $payload['subetapa'];
            unset($payload['subetapa']);
        }

        return array_intersect_key($payload, array_flip(self::COLUNAS_SERIE));
    }

    /**
     * @param  string|null  $grupoMec  {@see CursoGrupoMec} — evita ambiguidade em «1º ano» etc.
     * @return array<string, mixed>|null
     */
    public static function resolver(string $nomeSerie, ?string $padraoInfantil = null, ?string $grupoMec = null): ?array
    {
        $nome = self::normalizarNomeSerie($nomeSerie);

        if ($grupoMec === CursoGrupoMec::MEDIO) {
            $meta = self::buscarEm(CursosBnccMetadados::seriesEnsinoMedio(), $nome);

            return $meta ?? self::resolverPorNumeroAno($nome, CursoGrupoMec::MEDIO, $padraoInfantil);
        }

        if ($grupoMec === CursoGrupoMec::FUNDAMENTAL) {
            $meta = self::buscarEm(CursosBnccMetadados::seriesEnsinoFundamental(), $nome);

            return $meta ?? self::resolverPorNumeroAno($nome, CursoGrupoMec::FUNDAMENTAL, $padraoInfantil);
        }

        if ($grupoMec === CursoGrupoMec::EJA) {
            return self::buscarEm(CursosBnccMetadados::seriesEja(), $nome);
        }

        $infantil = EducacaoInfantilDefinicoes::metadadosPorNomeSerie($nome, $padraoInfantil);
        if ($infantil !== null) {
            return $infantil;
        }

        $fundamental = self::buscarEm(CursosBnccMetadados::seriesEnsinoFundamental(), $nome);
        if ($fundamental !== null) {
            return $fundamental;
        }

        $medio = self::buscarEm(CursosBnccMetadados::seriesEnsinoMedio(), $nome);
        if ($medio !== null) {
            return $medio;
        }

        return self::resolverPorNumeroAno($nome, null, $padraoInfantil);
    }

    /**
     * @param  list<array<string, mixed>>  $definicoes
     * @return array<string, mixed>|null
     */
    private static function buscarEm(array $definicoes, string $nome): ?array
    {
        $nomeNorm = mb_strtolower($nome);

        foreach ($definicoes as $def) {
            if (mb_strtolower(self::normalizarNomeSerie($def['nm_serie'])) === $nomeNorm) {
                return self::atributosGravacaoSerie($def);
            }
        }

        return null;
    }

    /**
     * Unifica variantes comuns («1 ANO», «1° ano», «1º ano»).
     */
    public static function normalizarNomeSerie(string $nomeSerie): string
    {
        $nome = trim(preg_replace('/\s+/u', ' ', $nomeSerie) ?? $nomeSerie);

        if (preg_match('/^(\d+)\s*(?:º|°|o)?\s*ano$/ui', $nome, $m)) {
            return $m[1].'º ano';
        }

        return $nome;
    }

    private static function resolverPorNumeroAno(string $nome, ?string $grupoMec, ?string $padraoInfantil): ?array
    {
        if (!preg_match('/^(\d+)\s*(?:º|°|o)?\s*ano$/ui', $nome, $m)) {
            return null;
        }

        return self::resolver($m[1].'º ano', $padraoInfantil, $grupoMec);
    }
}
