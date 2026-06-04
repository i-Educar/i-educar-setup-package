<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyGrade;

/**
 * Definições de séries da Educação Infantil por slug de padrão.
 */
final class EducacaoInfantilDefinicoes
{
    public const CURSO_NOME = 'Educação Infantil';

    public const CARGA_HORARIA = 800;

    public const DIAS_LETIVOS = 200;

    /** @see FormacaoContinuada::CRECHE */
    public const ETAPA_EDUCACENSO_CRECHE = 1;

    /** @see FormacaoContinuada::PRE_ESCOLA */
    public const ETAPA_EDUCACENSO_PRE_ESCOLA = 2;

    /** Única série do padrão atual sem prefixo G + número. */
    public const SERIE_BERCARIO = 'Berçário';

    /** Quantidade de etapas G (G1 a G5). */
    public const QTD_GRUPOS = 5;

    /**
     * Nomenclatura antiga (5 grupos, com algarismos romanos) — candidata a migração/desativação.
     *
     * @var list<string>
     */
    public const SERIES_NOMES_LEGADOS_GRUPOS = [
        'Grupo I',
        'Grupo II',
        'Grupo III',
        'Grupo 4',
        'Grupo 5',
    ];

    /**
     * Séries com nomenclatura Educacenso ou legada (comum em bases já implantadas).
     *
     * @var list<string>
     */
    /**
     * Variantes já gravadas sem espaço (G1) ou com «Grupo» — migração para «G N».
     *
     * @var list<string>
     */
    public const SERIES_NOMES_VARIANTES_GRUPO = [
        'G1',
        'G2',
        'G3',
        'G4',
        'G5',
        'Grupo 1',
        'Grupo 2',
        'Grupo 3',
        'Grupo 4',
        'Grupo 5',
        'G I',
        'G II',
        'G III',
        'G IV',
        'G V',
    ];

    public const SERIES_NOMES_ALTERNATIVOS_BNCC = [
        'Berçário I',
        'Berçário II',
        'Maternal',
        'Pré-Escolar',
        'Pré-escola',
        'Pre-Escolar',
        'Creche (0 a 3 anos)',
        'Pré-escola (4 e 5 anos)',
    ];

    /**
     * @return list<array{
     *   nm_serie: string,
     *   etapa_curso: int,
     *   etapa_educacenso: int,
     *   subetapa: string,
     *   concluinte: int,
     *   idade_inicial: int,
     *   idade_final: int,
     *   idade_ideal: int
     * }>
     */
    public static function series(string $padrao): array
    {
        return match (EducacaoInfantilSetupPadrao::resolve($padrao)) {
            EducacaoInfantilSetupPadrao::BNCC_4_ETAPAS => self::seriesBnccQuatroEtapas(),
            default => self::seriesBercarioG1G5(),
        };
    }

    /**
     * Nome canônico: «G» + número natural (1–5), ex.: «G 1». Sem algarismos romanos.
     */
    public static function nomeSerieGrupo(int $numero): string
    {
        if ($numero < 1 || $numero > self::QTD_GRUPOS) {
            throw new \InvalidArgumentException(
                'Número de grupo inválido: '.$numero.'. Use 1 a '.self::QTD_GRUPOS.'.'
            );
        }

        return 'G '.$numero;
    }

    /**
     * Extrai o número do grupo a partir do nome da série (G 1, G1, Grupo 1, etc.).
     */
    public static function numeroGrupoDeNomeSerie(string $nomeSerie): ?int
    {
        $nome = trim($nomeSerie);

        if (preg_match('/^G\s*(\d)$/u', $nome, $m)) {
            return (int) $m[1];
        }

        if (preg_match('/^Grupo\s*(\d)$/u', $nome, $m)) {
            return (int) $m[1];
        }

        return match ($nome) {
            'Grupo I', 'G I' => 1,
            'Grupo II', 'G II' => 2,
            'Grupo III', 'G III' => 3,
            'Grupo IV', 'G IV' => 4,
            'Grupo 4' => 4,
            'Grupo V', 'G V', 'Grupo 5' => 5,
            default => null,
        };
    }

    /**
     * Sigla de turma: Berçário → Ber{ano}; G N → GN{ano} (sem espaço na sigla).
     */
    /**
     * Metadados de série por nome (padrão infantil, BNCC infantil ou mapeamento legado).
     *
     * @return array<string, mixed>|null
     */
    public static function metadadosPorNomeSerie(string $nomeSerie, ?string $padraoInfantil = null): ?array
    {
        $nome = SerieMetadadosCatalogo::normalizarNomeSerie($nomeSerie);
        $padrao = EducacaoInfantilSetupPadrao::resolve($padraoInfantil ?? EducacaoInfantilSetupPadrao::PADRAO);

        foreach (self::series($padrao) as $def) {
            if (mb_strtolower($def['nm_serie']) === mb_strtolower($nome)) {
                return self::completarMetadadosSerie($def);
            }
        }

        $numeroGrupo = self::numeroGrupoDeNomeSerie($nome);
        if ($numeroGrupo !== null) {
            return self::metadadosPorNomeSerie(self::nomeSerieGrupo($numeroGrupo), $padrao);
        }

        foreach (CursosBnccMetadados::seriesBnccInfantil() as $def) {
            if (mb_strtolower($def['nm_serie']) === mb_strtolower($nome)) {
                return self::completarMetadadosSerie($def);
            }
        }

        $mapa = self::mapeamentoNomesSeriesMigracao($padrao);
        if (isset($mapa[$nome])) {
            return self::metadadosPorNomeSerie($mapa[$nome], $padrao);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $def
     * @return array<string, mixed>
     */
    public static function completarMetadadosSerie(array $def): array
    {
        return SerieMetadadosCatalogo::atributosGravacaoSerie($def);
    }

    public static function siglaTurma(string $nomeSerie, int $ano): string
    {
        if ($nomeSerie === self::SERIE_BERCARIO) {
            return 'Ber'.$ano;
        }

        $numero = self::numeroGrupoDeNomeSerie($nomeSerie);
        if ($numero !== null) {
            return 'G'.$numero.$ano;
        }

        return mb_substr($nomeSerie, 0, 3).$ano;
    }

    /**
     * Mapeamento de nomes de série (padrão de origem → padrão destino) para migrar turmas do ano vigente.
     *
     * @return array<string, string> nm_serie_origem => nm_serie_destino
     */
    public static function mapeamentoNomesSeriesMigracao(string $padraoDestino): array
    {
        return match (EducacaoInfantilSetupPadrao::resolve($padraoDestino)) {
            EducacaoInfantilSetupPadrao::BNCC_4_ETAPAS => array_merge([
                'Berçário' => 'Berçário I',
                self::nomeSerieGrupo(1) => 'Berçário II',
                self::nomeSerieGrupo(2) => 'Maternal',
                self::nomeSerieGrupo(3) => 'Maternal',
                self::nomeSerieGrupo(4) => 'Pré-Escolar',
                self::nomeSerieGrupo(5) => 'Pré-Escolar',
                'Grupo I' => 'Berçário I',
                'Grupo II' => 'Berçário II',
                'Grupo III' => 'Maternal',
                'Grupo 4' => 'Pré-Escolar',
                'Grupo 5' => 'Pré-Escolar',
            ], self::mapeamentoVariantesGrupoParaBncc()),
            default => array_merge([
                'Berçário I' => self::SERIE_BERCARIO,
                'Berçário II' => self::nomeSerieGrupo(1),
                'Maternal' => self::nomeSerieGrupo(3),
                'Pré-Escolar' => self::nomeSerieGrupo(5),
                'Pré-escola' => self::nomeSerieGrupo(5),
                'Pre-Escolar' => self::nomeSerieGrupo(5),
                'Grupo I' => self::SERIE_BERCARIO,
                'Grupo II' => self::nomeSerieGrupo(1),
                'Grupo III' => self::nomeSerieGrupo(2),
                'Grupo 4' => self::nomeSerieGrupo(4),
                'Grupo 5' => self::nomeSerieGrupo(5),
                'Creche (0 a 3 anos)' => self::SERIE_BERCARIO,
                'Pré-escola (4 e 5 anos)' => self::nomeSerieGrupo(4),
            ], self::mapeamentoVariantesGrupoParaBercarioG1G5()),
        };
    }

    /**
     * @return array<string, string>
     */
    private static function mapeamentoVariantesGrupoParaBercarioG1G5(): array
    {
        $mapa = [];

        foreach (self::SERIES_NOMES_VARIANTES_GRUPO as $variante) {
            $numero = self::numeroGrupoDeNomeSerie($variante);
            if ($numero !== null) {
                $mapa[$variante] = self::nomeSerieGrupo($numero);
            }
        }

        return $mapa;
    }

    /**
     * @return array<string, string>
     */
    private static function mapeamentoVariantesGrupoParaBncc(): array
    {
        $mapa = [];

        foreach (self::SERIES_NOMES_VARIANTES_GRUPO as $variante) {
            $numero = self::numeroGrupoDeNomeSerie($variante);
            if ($numero === null) {
                continue;
            }

            $mapa[$variante] = match ($numero) {
                1 => 'Berçário I',
                2 => 'Berçário II',
                3 => 'Maternal',
                default => 'Pré-Escolar',
            };
        }

        return $mapa;
    }

    /**
     * Resolve o nome da série destino para migração (mapeamento explícito + etapa no nome legado).
     */
    public static function nomeSerieDestinoMigracao(string $nomeSerieOrigem, LegacyGrade $serieOrigem, string $padraoDestino): ?string
    {
        $padrao = EducacaoInfantilSetupPadrao::resolve($padraoDestino);
        $mapa = self::mapeamentoNomesSeriesMigracao($padrao);

        if (isset($mapa[$nomeSerieOrigem])) {
            return $mapa[$nomeSerieOrigem];
        }

        if ($padrao !== EducacaoInfantilSetupPadrao::BERCARIO_G1_G5) {
            return null;
        }

        $etapa = (int) $serieOrigem->etapa_curso;

        if ($nomeSerieOrigem === 'Pré-escola (4 e 5 anos)') {
            return $etapa >= 5 ? self::nomeSerieGrupo(5) : self::nomeSerieGrupo(4);
        }

        if ($nomeSerieOrigem === 'Creche (0 a 3 anos)') {
            return match ($etapa) {
                2 => self::nomeSerieGrupo(1),
                3 => self::nomeSerieGrupo(2),
                4 => self::nomeSerieGrupo(3),
                default => self::SERIE_BERCARIO,
            };
        }

        $numero = self::numeroGrupoDeNomeSerie($nomeSerieOrigem);
        if ($numero !== null) {
            return self::nomeSerieGrupo($numero);
        }

        return null;
    }

    /**
     * Nomes de séries do outro padrão — candidatas a desativação quando sem turmas ativas.
     *
     * @return list<string>
     */
    public static function seriesOutroPadraoParaDesativar(string $padraoAtivo): array
    {
        $nomesAtivos = array_column(self::series($padraoAtivo), 'nm_serie');

        return match (EducacaoInfantilSetupPadrao::resolve($padraoAtivo)) {
            EducacaoInfantilSetupPadrao::BNCC_4_ETAPAS => array_values(array_unique(array_merge(
                array_diff(array_column(self::seriesBercarioG1G5(), 'nm_serie'), $nomesAtivos),
                array_diff(self::SERIES_NOMES_LEGADOS_GRUPOS, $nomesAtivos)
            ))),
            default => array_values(array_unique(array_merge(
                array_diff(
                    array_column(self::seriesBnccQuatroEtapas(), 'nm_serie'),
                    $nomesAtivos
                ),
                array_diff(self::SERIES_NOMES_ALTERNATIVOS_BNCC, $nomesAtivos),
                array_diff(self::SERIES_NOMES_LEGADOS_GRUPOS, $nomesAtivos),
                array_diff(self::SERIES_NOMES_VARIANTES_GRUPO, $nomesAtivos)
            ))),
        };
    }

    /**
     * Berçário (6 meses a 1 ano) + G 1–G 5 (números naturais). Sequência: etapa_curso 1 → 6.
     *
     * @return list<array{nm_serie: string, etapa_curso: int, etapa_educacenso: int, subetapa: string, concluinte: int}>
     */
    private static function seriesBercarioG1G5(): array
    {
        $series = [
            [
                'nm_serie' => self::SERIE_BERCARIO,
                'etapa_curso' => 1,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => '6 meses a 1 ano',
                'concluinte' => 1,
                'idade_inicial' => 0,
                'idade_final' => 1,
                'idade_ideal' => 1,
            ],
        ];

        $grupos = [
            [1, '1 ano', self::ETAPA_EDUCACENSO_CRECHE, 1, 1, 1, 1],
            [2, '2 anos', self::ETAPA_EDUCACENSO_CRECHE, 1, 2, 2, 2],
            [3, '3 anos', self::ETAPA_EDUCACENSO_CRECHE, 1, 3, 3, 3],
            [4, '4 anos', self::ETAPA_EDUCACENSO_PRE_ESCOLA, 1, 4, 4, 4],
            [5, '5 anos', self::ETAPA_EDUCACENSO_PRE_ESCOLA, 2, 5, 5, 5],
        ];

        foreach ($grupos as [$numero, $idadeTxt, $educacenso, $concluinte, $iIni, $iFim, $iIdeal]) {
            $series[] = [
                'nm_serie' => self::nomeSerieGrupo($numero),
                'etapa_curso' => $numero + 1,
                'etapa_educacenso' => $educacenso,
                'subetapa' => $idadeTxt,
                'concluinte' => $concluinte,
                'idade_inicial' => $iIni,
                'idade_final' => $iFim,
                'idade_ideal' => $iIdeal,
            ];
        }

        return $series;
    }

    /**
     * Alinhado a {@see ConfiguracaoEscolarSeeder::definicaoCursosBnccEtapas()}.
     *
     * @return list<array{nm_serie: string, etapa_curso: int, etapa_educacenso: int, subetapa: string, concluinte: int}>
     */
    private static function seriesBnccQuatroEtapas(): array
    {
        return [
            ...array_map(
                static fn (array $def) => array_merge($def, [
                    'carga_horaria' => self::CARGA_HORARIA,
                    'dias_letivos' => self::DIAS_LETIVOS,
                ]),
                CursosBnccMetadados::seriesBnccInfantil()
            ),
        ];
    }
}
