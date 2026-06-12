<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyGrade;
use App\Models\LegacyGradeSequence;
use App\Models\LegacyRegistration;
use App\Models\LegacySchool;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacySchoolCourse;
use App_Model_MatriculaSituacao;
use Database\Seeders\GerarTurmasSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Prepara continuidade letiva em redes que migraram o padrão de séries (setup):
 * anos letivos 2024–2026, encerramento de matrículas antigas, realinhamento de série
 * nas matrículas legadas e sequência de enturmação para matricular em {@see $anoVigente}.
 */
final class ContinuidadeLetivaMunicipalService
{
    private const USUARIO_CAD = 1;

    /** @see App_Model_MatriculaSituacao::EM_ANDAMENTO */
    private const SITUACOES_ENCERRAR = [3, 7];

    public function __construct(
        private readonly ?Command $command = null,
        private readonly ?Seeder $seederHost = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anosLetivos  ex.: [2024, 2025, 2026]
     * @param  list<int>  $anosEsvaziar  anos a remover da operação (vácuo letivo), ex.: [2025]
     */
    public function aplicar(
        array $instituicaoIds,
        string $padraoInfantil,
        int $anoVigente,
        array $anosLetivos,
        bool $gerarTurmasAnosAnteriores = true,
        bool $dryRun = false,
        array $anosEsvaziar = [],
        bool $forcarEsvaziarAnos = false,
    ): ContinuidadeLetivaResultado {
        $resultado = new ContinuidadeLetivaResultado;
        $padraoInfantil = EducacaoInfantilSetupPadrao::resolve($padraoInfantil);

        if ($instituicaoIds === []) {
            $resultado->avisos[] = 'Nenhuma instituição informada.';

            return $resultado;
        }

        $anosLetivos = array_values(array_unique(array_map('intval', $anosLetivos)));
        $anosEsvaziar = array_values(array_unique(array_map('intval', $anosEsvaziar)));
        sort($anosLetivos);

        $escolas = LegacySchool::query()
            ->whereIn('ref_cod_instituicao', $instituicaoIds)
            ->where('ativo', 1)
            ->pluck('cod_escola')
            ->map(fn ($v) => (int) $v)
            ->all();

        if ($escolas === []) {
            $resultado->avisos[] = 'Nenhuma escola ativa nas instituições alvo.';

            return $resultado;
        }

        $anosOperacao = array_values(array_diff($anosLetivos, $anosEsvaziar));

        $this->command?->info(sprintf(
            '[ContinuidadeLetiva] Instituições %s | anos %s | vigente %d%s',
            implode(',', $instituicaoIds),
            implode(', ', $anosLetivos),
            $anoVigente,
            $anosEsvaziar !== [] ? ' | vácuo: '.implode(', ', $anosEsvaziar) : ''
        ));

        if ($anosEsvaziar !== []) {
            $resultado->anoVazio = (new AnoLetivoVazioMunicipalService($this->command))->esvaziar(
                instituicaoIds: $instituicaoIds,
                codEscolas: $escolas,
                anos: $anosEsvaziar,
                forcar: $forcarEsvaziarAnos,
                dryRun: $dryRun,
            );
            foreach ($resultado->anoVazio->avisos as $aviso) {
                $resultado->avisos[] = $aviso;
            }
        }

        $resultado->anosLetivosGarantidos = $this->garantirAnosLetivosEscolas(
            $escolas,
            $anosOperacao,
            $anoVigente,
            $dryRun
        );
        $this->garantirAnosLetivosEmVinculosCurso($escolas, $anosOperacao, $dryRun);

        foreach ($anosOperacao as $ano) {
            if ($ano >= $anoVigente) {
                continue;
            }
            $resultado->matriculasEncerradasAprovadas += $this->encerrarAnoMatriculas(
                $instituicaoIds,
                $ano,
                $dryRun
            );
        }

        $anosRealinhar = array_values(array_filter($anosOperacao, fn (int $a) => $a < $anoVigente));
        $resultado->matriculasSerieRealinhadas = $this->realinharSeriesMatriculas(
            $instituicaoIds,
            $anosRealinhar,
            $padraoInfantil,
            $dryRun
        );

        if (!$dryRun) {
            (new SequenciaEnturmacaoRevisorService($this->command))->revisar(
                instituicaoIds: $instituicaoIds,
                padraoInfantil: $padraoInfantil,
                dryRun: false,
                gruposMec: [CursoGrupoMec::INFANTIL, CursoGrupoMec::FUNDAMENTAL],
            );

            $this->executarGerarSequenciaEnturmacao($anoVigente);
            $resultado->sequenciasLegadasCriadas = $this->garantirPontesSequenciaSeriesLegadas(
                $instituicaoIds,
                $padraoInfantil
            );

            if ($gerarTurmasAnosAnteriores) {
                $anosTurmas = array_values(array_filter(
                    $anosOperacao,
                    fn (int $a) => $a >= $anoVigente - 1 && $a <= $anoVigente
                ));
                (new EscolaSerieGarantidorService($this->command))
                    ->garantir($escolas, $anosTurmas);
                $resultado->turmasGeradas = $this->gerarTurmas($anosTurmas);
            }

            foreach ([$anoVigente - 1, $anoVigente] as $anoMeta) {
                if (!in_array($anoMeta, $anosOperacao, true)) {
                    continue;
                }
                (new CadastroEscolarMetadadosService($this->command))->aplicarIdadesReferenciaAnoVigente(
                    instituicaoIds: $instituicaoIds,
                    padraoInfantil: $padraoInfantil,
                    anoLetivo: $anoMeta,
                    dryRun: false,
                );
            }
        }

        $this->command?->info(sprintf(
            '[ContinuidadeLetiva] Anos letivos: %d | matrículas aprovadas (encerramento): %d | séries realinhadas: %d | pontes sequência legada: %d',
            $resultado->anosLetivosGarantidos,
            $resultado->matriculasEncerradasAprovadas,
            $resultado->matriculasSerieRealinhadas,
            $resultado->sequenciasLegadasCriadas
        ));

        if ($anosEsvaziar !== []) {
            $resultado->avisos[] = sprintf(
                'Ano(s) em vácuo (%s): sem ano letivo ativo, turmas nem matrículas operacionais nesse período.',
                implode(', ', $anosEsvaziar)
            );
        }

        $resultado->avisos[] = 'Matrículas em anos anteriores ao vigente não são importadas automaticamente: use Educacenso '
            .'ou cadastro manual. Este passo prepara séries, sequência e turmas nos anos em operação.';

        return $resultado;
    }

    /**
     * @param  list<int>  $codEscolas
     * @param  list<int>  $anos
     */
    private function garantirAnosLetivosEscolas(array $codEscolas, array $anos, int $anoVigente, bool $dryRun): int
    {
        $criados = 0;

        foreach ($codEscolas as $codEscola) {
            foreach ($anos as $ano) {
                $andamento = $ano < $anoVigente
                    ? LegacySchoolAcademicYear::FINALIZED
                    : LegacySchoolAcademicYear::IN_PROGRESS;

                if ($dryRun) {
                    $criados++;

                    continue;
                }

                $registro = LegacySchoolAcademicYear::query()->firstOrCreate(
                    [
                        'ref_cod_escola' => $codEscola,
                        'ano' => $ano,
                    ],
                    [
                        'ref_usuario_cad' => self::USUARIO_CAD,
                        'andamento' => $andamento,
                        'ativo' => 1,
                    ]
                );

                if ($registro->andamento !== $andamento || $registro->ativo != 1) {
                    $registro->update([
                        'andamento' => $andamento,
                        'ativo' => 1,
                        'ref_usuario_exc' => $ano < $anoVigente ? self::USUARIO_CAD : null,
                    ]);
                }

                $criados++;
            }
        }

        return $criados;
    }

    /**
     * @param  list<int>  $codEscolas
     * @param  list<int>  $anos
     */
    private function garantirAnosLetivosEmVinculosCurso(array $codEscolas, array $anos, bool $dryRun): void
    {
        if ($dryRun) {
            return;
        }

        LegacySchoolCourse::query()
            ->whereIn('ref_cod_escola', $codEscolas)
            ->where('ativo', 1)
            ->each(function (LegacySchoolCourse $vinculo) use ($anos): void {
                $atuais = $this->parsePgIntArray($vinculo->anos_letivos);
                $merged = array_values(array_unique(array_merge($atuais, $anos)));
                sort($merged);

                if ($merged === $atuais) {
                    return;
                }

                $vinculo->update(['anos_letivos' => '{'.implode(',', $merged).'}']);
            });
    }

    /**
     * @param  array<int>  $instituicaoIds
     */
    private function encerrarAnoMatriculas(array $instituicaoIds, int $ano, bool $dryRun): int
    {
        $query = LegacyRegistration::query()
            ->where('ano', $ano)
            ->where('ativo', 1)
            ->whereIn('aprovado', self::SITUACOES_ENCERRAR)
            ->whereHas('school', fn ($q) => $q->whereIn('ref_cod_instituicao', $instituicaoIds));

        $total = (clone $query)->count();

        if (!$dryRun && $total > 0) {
            $query->update(['aprovado' => App_Model_MatriculaSituacao::APROVADO]);
        }

        LegacySchoolAcademicYear::query()
            ->where('ano', $ano)
            ->where('ativo', 1)
            ->whereHas('school', fn ($q) => $q->whereIn('ref_cod_instituicao', $instituicaoIds))
            ->where('andamento', '!=', LegacySchoolAcademicYear::FINALIZED)
            ->update([
                'andamento' => LegacySchoolAcademicYear::FINALIZED,
                'ref_usuario_exc' => self::USUARIO_CAD,
            ]);

        return $total;
    }

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anos
     */
    private function realinharSeriesMatriculas(
        array $instituicaoIds,
        array $anos,
        string $padraoInfantil,
        bool $dryRun,
    ): int {
        if ($anos === []) {
            return 0;
        }

        $atualizadas = 0;
        $cacheCanonica = [];

        LegacyRegistration::query()
            ->whereIn('ano', $anos)
            ->where('ativo', 1)
            ->whereHas('school', fn ($q) => $q->whereIn('ref_cod_instituicao', $instituicaoIds))
            ->with(['grade', 'course'])
            ->orderBy('cod_matricula')
            ->chunkById(200, function ($matriculas) use (
                $padraoInfantil,
                $dryRun,
                &$atualizadas,
                &$cacheCanonica
            ): void {
                foreach ($matriculas as $matricula) {
                    if (!$matricula instanceof LegacyRegistration) {
                        continue;
                    }

                    $serie = $matricula->grade;
                    if ($serie === null) {
                        continue;
                    }

                    $chave = (int) $serie->cod_serie;
                    if (!isset($cacheCanonica[$chave])) {
                        $cacheCanonica[$chave] = $this->resolverSerieCanonica($serie, $padraoInfantil);
                    }

                    $canonica = $cacheCanonica[$chave];
                    if ($canonica === null) {
                        continue;
                    }

                    $codSerieNova = (int) $canonica->cod_serie;
                    $codCursoNovo = (int) $canonica->ref_cod_curso;

                    if (
                        (int) $matricula->ref_ref_cod_serie === $codSerieNova
                        && (int) $matricula->ref_cod_curso === $codCursoNovo
                    ) {
                        continue;
                    }

                    if (!$dryRun) {
                        $matricula->update([
                            'ref_ref_cod_serie' => $codSerieNova,
                            'ref_cod_curso' => $codCursoNovo,
                        ]);
                    }

                    $atualizadas++;
                }
            });

        return $atualizadas;
    }

    private function resolverSerieCanonica(LegacyGrade $serie, string $padraoInfantil): ?LegacyGrade
    {
        if ((int) $serie->ativo === 1) {
            $grupo = CursoGrupoMec::grupoPorNomeCurso($serie->course?->nm_curso ?? '');
            if ($grupo === CursoGrupoMec::INFANTIL) {
                $nomesPadrao = array_column(EducacaoInfantilDefinicoes::series($padraoInfantil), 'nm_serie');
                if (in_array($serie->nm_serie, $nomesPadrao, true)) {
                    return $serie;
                }
            } else {
                return $serie;
            }
        }

        $curso = LegacyCourse::query()->whereKey($serie->ref_cod_curso)->first();
        if ($curso === null) {
            return null;
        }

        $grupo = CursoGrupoMec::grupoPorNomeCurso($curso->nm_curso);
        $nomeDestino = null;

        if ($grupo === CursoGrupoMec::INFANTIL) {
            $nomeDestino = EducacaoInfantilDefinicoes::nomeSerieDestinoMigracao(
                (string) $serie->nm_serie,
                $serie,
                $padraoInfantil
            ) ?? (EducacaoInfantilDefinicoes::mapeamentoNomesSeriesMigracao($padraoInfantil)[(string) $serie->nm_serie] ?? null);
        } elseif ($grupo === CursoGrupoMec::FUNDAMENTAL) {
            $nomeDestino = $this->normalizarNomeSerieFundamental((string) $serie->nm_serie);
        }

        if ($nomeDestino === null) {
            return null;
        }

        return LegacyGrade::query()
            ->where('ref_cod_curso', $curso->cod_curso)
            ->where('ativo', 1)
            ->whereRaw('upper(nm_serie) = upper(?)', [$nomeDestino])
            ->first();
    }

    private function normalizarNomeSerieFundamental(string $nome): ?string
    {
        $nome = trim($nome);
        $padroes = CursosBnccMetadados::seriesEnsinoFundamental();

        foreach ($padroes as $def) {
            if (strcasecmp($nome, $def['nm_serie']) === 0) {
                return $def['nm_serie'];
            }
        }

        if (preg_match('/(\d+)/', $nome, $m)) {
            $n = (int) $m[1];
            if ($n >= 1 && $n <= 9) {
                return $n === 9 ? '9º ano' : "{$n}º ano";
            }
        }

        return null;
    }

    /**
     * Ponte série legada (inativa) → próxima série canônica, para bases que ainda referenciam cod_serie antigo.
     *
     * @param  array<int>  $instituicaoIds
     */
    private function garantirPontesSequenciaSeriesLegadas(array $instituicaoIds, string $padraoInfantil): int
    {
        $criadas = 0;
        $seriesUsadas = LegacyRegistration::query()
            ->where('ativo', 1)
            ->whereHas('school', fn ($q) => $q->whereIn('ref_cod_instituicao', $instituicaoIds))
            ->distinct()
            ->pluck('ref_ref_cod_serie')
            ->map(fn ($v) => (int) $v)
            ->all();

        foreach ($seriesUsadas as $codSerie) {
            $serie = LegacyGrade::query()->whereKey($codSerie)->first();
            if ($serie === null) {
                continue;
            }

            $canonica = $this->resolverSerieCanonica($serie, $padraoInfantil);
            if ($canonica === null || (int) $canonica->cod_serie === $codSerie) {
                continue;
            }

            $destino = LegacyGradeSequence::query()
                ->where('ref_serie_origem', $canonica->cod_serie)
                ->where('ativo', 1)
                ->value('ref_serie_destino');

            if ($destino === null) {
                continue;
            }

            $ligacao = LegacyGradeSequence::query()->updateOrCreate(
                ['ref_serie_origem' => $codSerie],
                [
                    'ref_usuario_cad' => self::USUARIO_CAD,
                    'ref_serie_destino' => (int) $destino,
                    'ativo' => 1,
                    'data_cadastro' => now(),
                    'data_exclusao' => null,
                    'ref_usuario_exc' => null,
                ]
            );

            if ($ligacao->wasRecentlyCreated) {
                $criadas++;
            }
        }

        return $criadas;
    }

    private function executarGerarSequenciaEnturmacao(int $ano): void
    {
        if ($this->seederHost !== null) {
            $this->seederHost->call(GerarSequenciaEnturmacaoCursosSeeder::class, false, ['ano' => $ano]);

            return;
        }

        $seeder = new GerarSequenciaEnturmacaoCursosSeeder;
        $seeder->setCommand($this->command);
        $seeder->run(['ano' => $ano]);
    }

    /**
     * @param  list<int>  $anos
     */
    private function gerarTurmas(array $anos): int
    {
        if ($this->seederHost !== null) {
            $this->seederHost->call(GerarTurmasSeeder::class, false, ['anos' => $anos]);

            return count($anos);
        }

        $seeder = new GerarTurmasSeeder;
        $seeder->setCommand($this->command);
        $seeder->run(['anos' => $anos]);

        return count($anos);
    }

    /**
     * @return list<int>
     */
    private function parsePgIntArray(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $str = is_string($value) ? trim($value, '{}') : (string) $value;

        if ($str === '') {
            return [];
        }

        return array_map('intval', explode(',', $str));
    }
}
