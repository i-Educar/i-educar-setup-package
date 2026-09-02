<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacyGrade;
use App\Models\LegacySchoolClass;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Define {@see LegacySchoolClass::$tipo_boletim} nas turmas ativas que ainda não possuem modelo,
 * com base na regra de avaliação da série/ano e no curso (EI → parecer descritivo).
 */
final class TipoBoletimTurmasService
{
  private const TIPO_NOTA_NUMERICA = 1;

  private const TIPO_NOTA_CONCEITUAL = 2;

  private const TIPO_NOTA_MISTA = 3;

  /** @see Portabilis_Model_Report_TipoBoletim::NUMERIC */
  private const BOLETIM_NUMERICO = 1;

  /** @see Portabilis_Model_Report_TipoBoletim::CONCEPTUAL */
  private const BOLETIM_CONCEITUAL = 2;

  /** @see Portabilis_Model_Report_TipoBoletim::PARECER_DESCRITIVO_GERAL */
  private const BOLETIM_PARECER_GERAL = 10;

  public function __construct(
    private readonly ?Command $command = null,
  ) {}

  /**
   * @param  array<int>  $instituicaoIds
   */
  public function aplicar(
    array $instituicaoIds,
    ?int $anoLetivo = null,
    bool $dryRun = false,
  ): TipoBoletimTurmasResultado {
    $resultado = new TipoBoletimTurmasResultado;
    $ano = $anoLetivo ?? (int) date('Y');

    if ($instituicaoIds === []) {
      $resultado->avisos[] = 'Nenhuma instituição informada para tipo de boletim.';

      return $resultado;
    }

    $turmas = LegacySchoolClass::query()
      ->whereIn('ref_cod_instituicao', $instituicaoIds)
      ->where('ano', $ano)
      ->where('ativo', 1)
      ->get();

    foreach ($turmas as $turma) {
      $resultado->turmasAnalisadas++;

      if ($turma->tipo_boletim !== null && (int) $turma->tipo_boletim > 0) {
        $resultado->turmasJaConfiguradas++;

        continue;
      }

      $tipoBoletim = $this->resolverTipoBoletim($turma, $ano);
      if ($tipoBoletim === null) {
        $resultado->avisos[] = sprintf(
          'Turma cod_turma=%s (%s): não foi possível inferir tipo_boletim.',
          $turma->cod_turma,
          $turma->nm_turma
        );

        continue;
      }

      if (!$dryRun) {
        $turma->tipo_boletim = $tipoBoletim;
        $turma->save();
      }

      $resultado->turmasAtualizadas++;
    }

    $this->command?->info(sprintf(
      '[TipoBoletim] Ano %d — analisadas: %d | atualizadas: %d | já configuradas: %d%s',
      $ano,
      $resultado->turmasAnalisadas,
      $resultado->turmasAtualizadas,
      $resultado->turmasJaConfiguradas,
      $dryRun ? ' (simulação)' : ''
    ));

    return $resultado;
  }

  private function resolverTipoBoletim(LegacySchoolClass $turma, int $ano): ?int
  {
    $curso = LegacyCourse::query()->whereKey($turma->ref_cod_curso)->first();
    if ($curso !== null) {
      $grupo = CursoGrupoMec::grupoPorNomeCurso((string) $curso->nm_curso);
      if ($grupo === CursoGrupoMec::INFANTIL) {
        return self::BOLETIM_PARECER_GERAL;
      }
    }

    $serieId = (int) $turma->ref_ref_cod_serie;
    $regraId = DB::table('modules.regra_avaliacao_serie_ano')
      ->where('serie_id', $serieId)
      ->where('ano_letivo', $ano)
      ->value('regra_avaliacao_id');

    if ($regraId === null) {
      $grade = LegacyGrade::query()->whereKey($serieId)->first();
      if ($grade !== null && $curso === null) {
        $curso = LegacyCourse::query()->whereKey($grade->ref_cod_curso)->first();
        if ($curso !== null && CursoGrupoMec::grupoPorNomeCurso((string) $curso->nm_curso) === CursoGrupoMec::INFANTIL) {
          return self::BOLETIM_PARECER_GERAL;
        }
      }

      return self::BOLETIM_NUMERICO;
    }

    $regra = LegacyEvaluationRule::query()->whereKey((int) $regraId)->first();
    if ($regra === null) {
      return self::BOLETIM_NUMERICO;
    }

    if ((int) $regra->parecer_descritivo === 1) {
      return self::BOLETIM_PARECER_GERAL;
    }

    return match ((int) $regra->tipo_nota) {
      self::TIPO_NOTA_CONCEITUAL => self::BOLETIM_CONCEITUAL,
      self::TIPO_NOTA_MISTA => self::BOLETIM_NUMERICO,
      default => self::BOLETIM_NUMERICO,
    };
  }
}
