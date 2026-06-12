<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyGrade;
use App\Models\LegacyGradeSequence;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * Revisa sequência de enturmação no curso adotado do padrão setup, considerando cursos/séries equivalentes no MEC.
 */
final class SequenciaEnturmacaoRevisorService
{
    private const USUARIO_CAD = 1;

    public function __construct(
        private readonly ?Command $artisan = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<string>|null  $gruposMec  Chaves de {@see CursoGrupoMec} (ex.: só {@see CursoGrupoMec::MEDIO}); null = todos.
     * @param  array<string, list<array{nm_serie: string, etapa_curso: int}>>|null  $catalogoSeriesPorGrupo
     *        Sobrescreve o catálogo interno (ex.: EJA municipal com séries customizadas).
     */
    public function revisar(
        array $instituicaoIds,
        string $padraoInfantil,
        bool $dryRun = false,
        ?array $gruposMec = null,
        ?array $catalogoSeriesPorGrupo = null,
    ): SequenciaEnturmacaoRevisaoResultado {
        $resultado = new SequenciaEnturmacaoRevisaoResultado;
        $padraoInfantil = EducacaoInfantilSetupPadrao::resolve($padraoInfantil);

        foreach ($instituicaoIds as $instituicaoId) {
            foreach (CursoGrupoMec::grupos() as $grupo => $meta) {
                if ($gruposMec !== null && !in_array($grupo, $gruposMec, true)) {
                    continue;
                }
                $this->revisarGrupo(
                    $instituicaoId,
                    $grupo,
                    $meta,
                    $padraoInfantil,
                    $resultado,
                    $dryRun,
                    $catalogoSeriesPorGrupo[$grupo] ?? null,
                );
            }
        }

        return $resultado;
    }

    /**
     * @param  array{label: string, curso_canonico: string, aliases: list<string>}  $meta
     */
    /**
     * @param  list<array{nm_serie: string, etapa_curso: int}>|null  $catalogoSeries
     */
    private function revisarGrupo(
        int $instituicaoId,
        string $grupo,
        array $meta,
        string $padraoInfantil,
        SequenciaEnturmacaoRevisaoResultado $resultado,
        bool $dryRun,
        ?array $catalogoSeries = null,
    ): void {
        $cursos = $this->cursosDoGrupo($instituicaoId, $meta['aliases']);
        if ($cursos->isEmpty()) {
            return;
        }

        $cursoAdotado = $this->escolherCursoAdotado($cursos, $meta['curso_canonico']);
        if ($cursoAdotado === null) {
            return;
        }

        $duplicados = $cursos->filter(fn (LegacyCourse $c) => (int) $c->cod_curso !== (int) $cursoAdotado->cod_curso);
        if ($duplicados->isNotEmpty()) {
            $nomes = $duplicados->pluck('nm_curso')->unique()->implode(', ');
            $resultado->avisos[] = sprintf(
                'Inst. %d | %s: curso adotado «%s» (cod %d); outros cadastros equivalentes: %s',
                $instituicaoId,
                $meta['label'],
                $cursoAdotado->nm_curso,
                $cursoAdotado->cod_curso,
                $nomes
            );
        }

        $definicoes = $catalogoSeries ?? $this->definicoesSeriesGrupo($grupo, $padraoInfantil);
        $seriesOrdenadas = $this->seriesOrdenadasPadrao($cursoAdotado, $grupo, $padraoInfantil, $definicoes);

        if (count($definicoes) >= 2 && count($seriesOrdenadas) < count($definicoes)) {
            $resultado->avisos[] = sprintf(
                'Inst. %d | %s: %d de %d séries do catálogo localizadas no curso «%s» — verifique nomes/etapas antes da matrícula sequencial.',
                $instituicaoId,
                $meta['label'],
                count($seriesOrdenadas),
                count($definicoes),
                $cursoAdotado->nm_curso
            );
        }

        if (count($seriesOrdenadas) < 2) {
            $resultado->avisos[] = sprintf(
                'Inst. %d | %s: menos de 2 séries do padrão no curso adotado — sequência não gerada.',
                $instituicaoId,
                $meta['label']
            );

            return;
        }

        $ligacoes = 0;
        for ($i = 0, $n = count($seriesOrdenadas); $i < $n - 1; $i++) {
            $origem = $seriesOrdenadas[$i];
            $destino = $seriesOrdenadas[$i + 1];

            if (!$dryRun) {
                LegacyGradeSequence::query()->updateOrCreate(
                    [
                        'ref_serie_origem' => $origem->cod_serie,
                    ],
                    [
                        'ref_usuario_cad' => self::USUARIO_CAD,
                        'ref_serie_destino' => $destino->cod_serie,
                        'ativo' => 1,
                        'data_cadastro' => now(),
                        'data_exclusao' => null,
                        'ref_usuario_exc' => null,
                    ]
                );
            }
            $ligacoes++;
        }

        $resultado->ligacoesCriadas += $ligacoes;
        $resultado->cursosAdotados[] = sprintf(
            '%s → %s (cod %d, %d ligações)',
            $meta['label'],
            $cursoAdotado->nm_curso,
            $cursoAdotado->cod_curso,
            $ligacoes
        );

        $this->artisan?->line(sprintf(
            '  %s: curso «%s» — %d ligação(ões) série→série',
            $meta['label'],
            $cursoAdotado->nm_curso,
            $ligacoes
        ));
    }

    /**
     * @param  list<string>  $aliases
     * @return Collection<int, LegacyCourse>
     */
    private function cursosDoGrupo(int $instituicaoId, array $aliases): Collection
    {
        $normalizados = array_map([CursoGrupoMec::class, 'normalizarNome'], $aliases);

        return LegacyCourse::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->where('nm_curso', '!=', 'Atendimento Educacional Especializado - AEE')
            ->get()
            ->filter(function (LegacyCourse $curso) use ($normalizados) {
                return in_array(CursoGrupoMec::normalizarNome($curso->nm_curso), $normalizados, true);
            })
            ->values();
    }

    /**
     * @param  Collection<int, LegacyCourse>  $cursos
     */
    private function escolherCursoAdotado(Collection $cursos, string $nomeCanonico): ?LegacyCourse
    {
        $preferido = $cursos->first(fn (LegacyCourse $c) => CursoGrupoMec::normalizarNome($c->nm_curso) === CursoGrupoMec::normalizarNome($nomeCanonico));
        if ($preferido !== null) {
            return $preferido;
        }

        return $cursos->sortBy('cod_curso')->first();
    }

    /**
     * @return list<array{nm_serie: string, etapa_curso: int}>
     */
    private function definicoesSeriesGrupo(string $grupo, string $padraoInfantil): array
    {
        return match ($grupo) {
            CursoGrupoMec::INFANTIL => EducacaoInfantilDefinicoes::series($padraoInfantil),
            CursoGrupoMec::FUNDAMENTAL => CursosBnccMetadados::seriesEnsinoFundamental(),
            CursoGrupoMec::MEDIO => CursosBnccMetadados::seriesEnsinoMedio(),
            CursoGrupoMec::EJA => CursosBnccMetadados::seriesEja(),
            default => [],
        };
    }

    /**
     * @param  list<array{nm_serie: string, etapa_curso: int}>  $definicoes
     * @return list<LegacyGrade>
     */
    private function seriesOrdenadasPadrao(
        LegacyCourse $curso,
        string $grupo,
        string $padraoInfantil,
        array $definicoes,
    ): array {
        if ($definicoes === []) {
            return LegacyGrade::query()
                ->where('ref_cod_curso', $curso->cod_curso)
                ->where('ativo', 1)
                ->orderBy('etapa_curso')
                ->orderBy('cod_serie')
                ->get()
                ->all();
        }

        $porNome = LegacyGrade::query()
            ->where('ref_cod_curso', $curso->cod_curso)
            ->where('ativo', 1)
            ->get()
            ->keyBy('nm_serie');

        $ordenadas = [];
        $usadas = [];

        foreach ($definicoes as $def) {
            $grade = $porNome->get($def['nm_serie']);
            if ($grade === null) {
                $grade = $this->localizarSerieEquivalente($porNome, $def['nm_serie'], $padraoInfantil, $grupo);
            }
            if ($grade === null && $grupo === CursoGrupoMec::EJA) {
                $grade = $this->localizarSeriePorEtapaCurso($curso, (int) $def['etapa_curso'], $usadas);
            }
            if ($grade instanceof LegacyGrade) {
                $cod = (int) $grade->cod_serie;
                if (!in_array($cod, $usadas, true)) {
                    $ordenadas[] = $grade;
                    $usadas[] = $cod;
                }
            }
        }

        if (count($ordenadas) >= 2) {
            return $ordenadas;
        }

        return $this->seriesOrdenadasPorEtapaCurso($curso, $definicoes);
    }

    /**
     * Ordena séries ativas pelo `etapa_curso` do catálogo (fallback EJA e migrações).
     *
     * @param  list<array{nm_serie: string, etapa_curso: int}>  $definicoes
     * @return list<LegacyGrade>
     */
    private function seriesOrdenadasPorEtapaCurso(LegacyCourse $curso, array $definicoes): array
    {
        $etapas = array_values(array_unique(array_map(
            fn (array $def) => (int) $def['etapa_curso'],
            $definicoes
        )));
        sort($etapas);

        if ($etapas === []) {
            return [];
        }

        $porEtapa = LegacyGrade::query()
            ->where('ref_cod_curso', $curso->cod_curso)
            ->where('ativo', 1)
            ->whereIn('etapa_curso', $etapas)
            ->orderBy('etapa_curso')
            ->orderBy('cod_serie')
            ->get()
            ->groupBy('etapa_curso');

        $ordenadas = [];
        foreach ($etapas as $etapa) {
            $grade = $porEtapa->get($etapa)?->first();
            if ($grade instanceof LegacyGrade) {
                $ordenadas[] = $grade;
            }
        }

        return $ordenadas;
    }

    /**
     * @param  list<int>  $ignorarCodSeries
     */
    private function localizarSeriePorEtapaCurso(LegacyCourse $curso, int $etapaCurso, array $ignorarCodSeries): ?LegacyGrade
    {
        return LegacyGrade::query()
            ->where('ref_cod_curso', $curso->cod_curso)
            ->where('ativo', 1)
            ->where('etapa_curso', $etapaCurso)
            ->when($ignorarCodSeries !== [], fn ($q) => $q->whereNotIn('cod_serie', $ignorarCodSeries))
            ->orderBy('cod_serie')
            ->first();
    }

    /**
     * @param  Collection<string, LegacyGrade>  $porNome
     */
    private function localizarSerieEquivalente(
        Collection $porNome,
        string $nomePadrao,
        string $padraoInfantil,
        string $grupo,
    ): ?LegacyGrade {
        if ($porNome->has($nomePadrao)) {
            return $porNome->get($nomePadrao);
        }

        if ($grupo === CursoGrupoMec::EJA) {
            foreach ($porNome as $nomeLegado => $grade) {
                if (EjaDefinicoes::serieLegadaEquivalente($nomeLegado) === $nomePadrao) {
                    return $grade;
                }
            }
        }

        $mapa = EducacaoInfantilDefinicoes::mapeamentoNomesSeriesMigracao($padraoInfantil);
        foreach ($porNome as $nomeLegado => $grade) {
            if (($mapa[$nomeLegado] ?? null) === $nomePadrao) {
                return $grade;
            }
        }

        return null;
    }
}
