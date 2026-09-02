<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Illuminate\Console\Command;

/**
 * Passos padrão ao final de um setup: auditoria de cursos/fluxo e definição de tipo_boletim nas turmas.
 */
final class SetupPosExecucaoService
{
  public function __construct(
    private readonly ?Command $command = null,
  ) {}

  /**
   * @param  array<int>  $instituicaoIds
   */
  public function aplicar(
    array $instituicaoIds,
    ?int $anoLetivo = null,
    bool $executarAuditoria = true,
    bool $corrigirAuditoria = true,
    bool $executarTipoBoletim = true,
    bool $dryRun = false,
  ): SetupPosExecucaoResultado {
    $resultado = new SetupPosExecucaoResultado;
    $ano = $anoLetivo ?? (int) date('Y');

    if ($instituicaoIds === []) {
      $this->command?->warn('[SetupPosExecucao] Nenhuma instituição alvo; etapas finais ignoradas.');

      return $resultado;
    }

    $this->command?->newLine();
    $this->command?->info('🔧 Etapas finais do setup (auditoria e tipos de boletim)…');

    if ($executarAuditoria) {
      $resultado->auditoriaExecutada = true;
      $resultado->auditoria = (new CursosFluxoAuditoriaService($this->command))->auditar(
        instituicaoIds: $instituicaoIds,
        anoLetivo: $ano,
        corrigir: $corrigirAuditoria,
        dryRun: $dryRun,
      );

      if ($resultado->auditoria->cursosComProblemas > 0 && !$corrigirAuditoria) {
        $this->command?->warn(
          'Auditoria encontrou pendências. Execute `ieducar:revisar-cursos-fluxo --corrigir` ou repita o setup.'
        );
      }
    }

    if ($executarTipoBoletim) {
      $resultado->tipoBoletimExecutado = true;
      $resultado->tipoBoletim = (new TipoBoletimTurmasService($this->command))->aplicar(
        instituicaoIds: $instituicaoIds,
        anoLetivo: $ano,
        dryRun: $dryRun,
      );
    }

    return $resultado;
  }
}
