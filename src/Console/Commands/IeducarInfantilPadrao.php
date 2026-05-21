<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilPadraoService;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilSetupPadrao;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Troca o padrão de Educação Infantil e adequa turmas do ano letivo informado.
 */
class IeducarInfantilPadrao extends Command
{
    protected $signature = 'ieducar:infantil-padrao
                            {--infantil=bercario-g1-g5 : Padrão alvo: bercario-g1-g5 (Berçário+G1–G5) ou bncc-4-etapas}
                            {--ano= : Ano letivo das turmas a migrar (padrão: ano corrente)}
                            {--dry-run : Lista o que seria feito sem gravar no banco}
                            {--apenas-turmas : Só migra turmas do ano (não reconfigura séries/vínculos antes)}
                            {--force-production : Permite execução em APP_ENV=production}';

    protected $description = 'Altera o padrão de Educação Infantil (Berçário+G1–G5 ou BNCC 4 etapas) e migra turmas do ano vigente';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use homologação ou --force-production.');

            return self::FAILURE;
        }

        try {
            $padrao = EducacaoInfantilSetupPadrao::resolve(
                $this->option('infantil') ?: env('IEDUCAR_SETUP_INFANTIL_PADRAO')
            );
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            $this->line('Slugs: '.implode(', ', EducacaoInfantilSetupPadrao::slugsAceitos()));

            return self::FAILURE;
        }

        $ano = $this->option('ano') !== null && $this->option('ano') !== ''
            ? (int) $this->option('ano')
            : (int) date('Y');

        if ($ano < 1900 || $ano > 2500) {
            $this->error('--ano inválido.');

            return self::FAILURE;
        }

        $instituicoes = EducacaoInfantilInstituicaoResolver::ids();
        if ($instituicoes === []) {
            $this->error('Nenhuma instituição encontrada.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $apenasTurmas = (bool) $this->option('apenas-turmas');

        $this->info('👶 Troca de padrão — Educação Infantil');
        $this->line('Instituições: '.implode(', ', array_map('strval', $instituicoes)));

        $resultado = (new EducacaoInfantilPadraoService($this))->aplicar(
            padrao: $padrao,
            instituicaoIds: $instituicoes,
            anoTurmas: $ano,
            dryRun: $dryRun,
            reconfigurarSeries: !$apenasTurmas,
        );

        $this->newLine();
        $this->table(
            ['Métrica', 'Quantidade'],
            [
                ['Turmas migradas para nova série', (string) $resultado->migradas],
                ['Turmas desativadas (origem vazia)', (string) $resultado->desativadas],
                ['Turmas vazias na destino removidas (conflito)', (string) $resultado->conflitosResolvidos],
                ['Turmas com conflito (não alteradas)', (string) $resultado->conflitos],
                ['Turmas já na série destino', (string) $resultado->ignoradas],
            ]
        );

        if ($dryRun) {
            $this->warn('Simulação concluída. Rode sem --dry-run para aplicar.');

            return self::SUCCESS;
        }

        $this->info('✅ Padrão infantil e turmas do ano '.$ano.' atualizados.');

        return self::SUCCESS;
    }
}
