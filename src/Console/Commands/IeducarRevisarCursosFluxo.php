<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\CursosFluxoAuditoriaService;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Audita cursos do setup (EI, EF, EM, AEE, AC, EJA) frente ao fluxo de matrícula do i-Educar.
 */
final class IeducarRevisarCursosFluxo extends Command
{
    protected $signature = 'ieducar:revisar-cursos-fluxo
                            {--ano= : Ano letivo para checar regra_avaliacao_serie_ano (padrão: ano corrente)}
                            {--corrigir : Aplica correções automáticas (modalidade, padrão ano, sequência, regras)}
                            {--dry-run : Com --corrigir, só lista o que seria alterado}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Revisa cursos do setup: modalidade, padrão ano escolar, sequência e regras de avaliação';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use --force-production.');

            return self::FAILURE;
        }

        $instituicoes = EducacaoInfantilInstituicaoResolver::ids();
        if ($instituicoes === []) {
            $this->error('Nenhuma instituição encontrada.');

            return self::FAILURE;
        }

        $ano = $this->option('ano') !== null && $this->option('ano') !== ''
            ? (int) $this->option('ano')
            : (int) date('Y');

        $corrigir = (bool) $this->option('corrigir');
        $dryRun = (bool) $this->option('dry-run');

        $this->info('🔍 Revisão de cursos — fluxo i-Educar');
        $this->line('Ano letivo (regras): '.$ano);
        $this->line('Instituições: '.implode(', ', array_map('strval', $instituicoes)));
        if ($corrigir) {
            $this->line('Modo: '.($dryRun ? 'simulação de correção' : 'correção automática'));
        } else {
            $this->line('Modo: somente auditoria (use --corrigir para ajustar)');
        }

        $resultado = (new CursosFluxoAuditoriaService($this))->auditar(
            instituicaoIds: $instituicoes,
            anoLetivo: $ano,
            corrigir: $corrigir,
            dryRun: $dryRun,
        );

        $this->newLine();
        $this->table(
            ['Métrica', 'Valor'],
            [
                ['Cursos auditados', (string) $resultado->cursosAuditados],
                ['Com problemas', (string) $resultado->cursosComProblemas],
                ['Correções', (string) $resultado->correcoesAplicadas],
                ['OK', (string) count($resultado->ok)],
            ]
        );

        foreach (array_slice($resultado->problemas, 0, 40) as $linha) {
            $this->warn($linha);
        }
        if (count($resultado->problemas) > 40) {
            $this->warn('… e mais '.(count($resultado->problemas) - 40).' problema(s).');
        }

        foreach (array_slice($resultado->correcoes, 0, 20) as $linha) {
            $this->line('  ✓ '.$linha);
        }

        if ($resultado->cursosComProblemas === 0) {
            $this->info('✅ Todos os cursos auditados estão adequados ao fluxo.');
        } elseif ($corrigir && !$dryRun) {
            $this->info('Correções aplicadas. Rode novamente sem --corrigir para validar.');
        } elseif (!$corrigir) {
            $this->line('Execute com --corrigir (e --force-production em produção) para ajustes automáticos.');
            $this->line('Comandos complementares: ieducar:ensino-medio, ieducar:eja, ieducar:atividades-complementares-ef --apenas-preparacao');
        }

        return $resultado->cursosComProblemas > 0 && !$corrigir ? self::FAILURE : self::SUCCESS;
    }
}
