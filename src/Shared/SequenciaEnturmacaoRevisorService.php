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
     */
    public function revisar(
        array $instituicaoIds,
        string $padraoInfantil,
        bool $dryRun = false,
        ?array $gruposMec = null,
    ): SequenciaEnturmacaoRevisaoResultado {
        $resultado = new SequenciaEnturmacaoRevisaoResultado;
        $padraoInfantil = EducacaoInfantilSetupPadrao::resolve($padraoInfantil);

        foreach ($instituicaoIds as $instituicaoId) {
            foreach (CursoGrupoMec::grupos() as $grupo => $meta) {
                if ($gruposMec !== null && !in_array($grupo, $gruposMec, true)) {
                    continue;
                }
                $this->revisarGrupo($instituicaoId, $grupo, $meta, $padraoInfantil, $resultado, $dryRun);
            }
        }

        return $resultado;
    }

    /**
     * @param  array{label: string, curso_canonico: string, aliases: list<string>}  $meta
     */
    private function revisarGrupo(
        int $instituicaoId,
        string $grupo,
        array $meta,
        string $padraoInfantil,
        SequenciaEnturmacaoRevisaoResultado $resultado,
        bool $dryRun,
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

        $seriesOrdenadas = $this->seriesOrdenadasPadrao($cursoAdotado, $grupo, $padraoInfantil);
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
     * @return list<LegacyGrade>
     */
    private function seriesOrdenadasPadrao(LegacyCourse $curso, string $grupo, string $padraoInfantil): array
    {
        /** @var list<array{nm_serie: string, etapa_curso: int}> $definicoes */
        $definicoes = match ($grupo) {
            CursoGrupoMec::INFANTIL => EducacaoInfantilDefinicoes::series($padraoInfantil),
            CursoGrupoMec::FUNDAMENTAL => CursosBnccMetadados::seriesEnsinoFundamental(),
            CursoGrupoMec::MEDIO => CursosBnccMetadados::seriesEnsinoMedio(),
            default => [],
        };

        $porNome = LegacyGrade::query()
            ->where('ref_cod_curso', $curso->cod_curso)
            ->where('ativo', 1)
            ->get()
            ->keyBy('nm_serie');

        $ordenadas = [];

        foreach ($definicoes as $def) {
            $grade = $porNome->get($def['nm_serie']);
            if ($grade === null) {
                $grade = $this->localizarSerieEquivalente($porNome, $def['nm_serie'], $padraoInfantil);
            }
            if ($grade instanceof LegacyGrade) {
                $ordenadas[] = $grade;
            }
        }

        if ($ordenadas !== []) {
            return $ordenadas;
        }

        return LegacyGrade::query()
            ->where('ref_cod_curso', $curso->cod_curso)
            ->where('ativo', 1)
            ->orderBy('etapa_curso')
            ->orderBy('cod_serie')
            ->get()
            ->all();
    }

    /**
     * @param  Collection<string, LegacyGrade>  $porNome
     */
    private function localizarSerieEquivalente(Collection $porNome, string $nomePadrao, string $padraoInfantil): ?LegacyGrade
    {
        if ($porNome->has($nomePadrao)) {
            return $porNome->get($nomePadrao);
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
