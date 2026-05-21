<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyGrade;
use Database\Seeders\ConfiguracaoEscolarSeeder;
use iEducar\Modules\Educacenso\Model\FormacaoContinuada;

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

    /**
     * @return list<array{
     *   nm_serie: string,
     *   etapa_curso: int,
     *   etapa_educacenso: int,
     *   subetapa: string,
     *   concluinte: int
     * }>
     */
    public static function series(string $padrao): array
    {
        return match (EducacaoInfantilSetupPadrao::resolve($padrao)) {
            EducacaoInfantilSetupPadrao::BNCC_4_ETAPAS => self::seriesBnccQuatroEtapas(),
            default => self::seriesGruposCinco(),
        };
    }

    /**
     * Séries com nomenclatura Educacenso ou legada (comum em bases já implantadas).
     *
     * @var list<string>
     */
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
     * Mapeamento de nomes de série (padrão de origem → padrão destino) para migrar turmas do ano vigente.
     *
     * @return array<string, string> nm_serie_origem => nm_serie_destino
     */
    public static function mapeamentoNomesSeriesMigracao(string $padraoDestino): array
    {
        $base = match (EducacaoInfantilSetupPadrao::resolve($padraoDestino)) {
            EducacaoInfantilSetupPadrao::BNCC_4_ETAPAS => [
                'Grupo I' => 'Berçário I',
                'Grupo II' => 'Berçário II',
                'Grupo III' => 'Maternal',
                'Grupo 4' => 'Pré-Escolar',
                'Grupo 5' => 'Pré-Escolar',
            ],
            default => [
                'Berçário I' => 'Grupo I',
                'Berçário II' => 'Grupo II',
                'Maternal' => 'Grupo III',
                'Pré-Escolar' => 'Grupo 4',
                'Pré-escola' => 'Grupo 4',
                'Pre-Escolar' => 'Grupo 4',
                'Creche (0 a 3 anos)' => 'Grupo I',
                'Pré-escola (4 e 5 anos)' => 'Grupo 4',
            ],
        };

        return $base;
    }

    /**
     * Resolve o nome da série destino para migração (mapeamento explícito + etapa no nome legado).
     */
    public static function nomeSerieDestinoMigracao(string $nomeSerieOrigem, LegacyGrade $serieOrigem, string $padraoDestino): ?string
    {
        $mapa = self::mapeamentoNomesSeriesMigracao($padraoDestino);

        if (isset($mapa[$nomeSerieOrigem])) {
            return $mapa[$nomeSerieOrigem];
        }

        if (EducacaoInfantilSetupPadrao::resolve($padraoDestino) !== EducacaoInfantilSetupPadrao::GRUPOS_5_CRECHE_PRE) {
            return null;
        }

        if ($nomeSerieOrigem === 'Pré-escola (4 e 5 anos)') {
            return (int) $serieOrigem->etapa_curso >= 5 ? 'Grupo 5' : 'Grupo 4';
        }

        if ($nomeSerieOrigem === 'Creche (0 a 3 anos)') {
            return match ((int) $serieOrigem->etapa_curso) {
                2 => 'Grupo II',
                3 => 'Grupo III',
                default => 'Grupo I',
            };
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
            EducacaoInfantilSetupPadrao::BNCC_4_ETAPAS => array_values(array_diff(
                array_column(self::seriesGruposCinco(), 'nm_serie'),
                $nomesAtivos
            )),
            default => array_values(array_unique(array_merge(
                array_diff(
                    array_column(self::seriesBnccQuatroEtapas(), 'nm_serie'),
                    $nomesAtivos
                ),
                array_diff(self::SERIES_NOMES_ALTERNATIVOS_BNCC, $nomesAtivos)
            ))),
        };
    }

    /**
     * @return list<array{nm_serie: string, etapa_curso: int, etapa_educacenso: int, subetapa: string, concluinte: int}>
     */
    private static function seriesGruposCinco(): array
    {
        return [
            [
                'nm_serie' => 'Grupo I',
                'etapa_curso' => 1,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Berçário — Creche',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Grupo II',
                'etapa_curso' => 2,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Berçário — Creche',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Grupo III',
                'etapa_curso' => 3,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Berçário — Creche',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Grupo 4',
                'etapa_curso' => 4,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_PRE_ESCOLA,
                'subetapa' => 'Pré-escola',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Grupo 5',
                'etapa_curso' => 5,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_PRE_ESCOLA,
                'subetapa' => 'Pré-escola',
                'concluinte' => 2,
            ],
        ];
    }

    /**
     * Alinhado a {@see ConfiguracaoEscolarSeeder::definicaoCursosBnccEtapas()}.
     *
     * @return list<array{nm_serie: string, etapa_curso: int, etapa_educacenso: int, subetapa: string, concluinte: int}>
     */
    private static function seriesBnccQuatroEtapas(): array
    {
        return [
            [
                'nm_serie' => 'Berçário I',
                'etapa_curso' => 1,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Creche',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Berçário II',
                'etapa_curso' => 2,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Creche',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Maternal',
                'etapa_curso' => 3,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_CRECHE,
                'subetapa' => 'Creche',
                'concluinte' => 1,
            ],
            [
                'nm_serie' => 'Pré-Escolar',
                'etapa_curso' => 4,
                'etapa_educacenso' => self::ETAPA_EDUCACENSO_PRE_ESCOLA,
                'subetapa' => 'Pré-escola',
                'concluinte' => 2,
            ],
        ];
    }
}
