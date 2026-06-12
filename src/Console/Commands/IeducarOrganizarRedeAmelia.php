<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaMunicipalData;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaOrganizarRedeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Comando único: organiza o ano vigente, aplica regras pedagógicas e corrige turmas existentes sem perder dados.
 */
final class IeducarOrganizarRedeAmelia extends Command
{
    protected $signature = 'ieducar:organizar-rede-amelia
                            {--ano= : Ano letivo vigente (padrão: 2026)}
                            {--sem-sync-escolas : Não sincroniza CSV de escolas}
                            {--sem-vacuo-2025 : Mantém 2025 na operação (não esvazia)}
                            {--force-esvaziar-2025 : Esvazia 2025 mesmo com enturmações ativas}
                            {--sem-turmas-novas : Não gera turmas faltantes (só corrige existentes)}
                            {--dry-run : Simula etapas iniciais sem gravar}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Amélia Rodrigues: organiza ano vigente, regras pedagógicas e corrige turmas (preserva dados)';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use --force-production.');

            return self::FAILURE;
        }

        $instituicoes = AmeliaRodriguesBaOrganizarRedeService::instituicoesAlvo();
        if ($instituicoes === []) {
            $this->error('Nenhuma instituição encontrada.');

            return self::FAILURE;
        }

        $ano = $this->option('ano') !== null && $this->option('ano') !== ''
            ? (int) $this->option('ano')
            : AmeliaRodriguesBaMunicipalData::ANO_VIGENTE;

        $this->info('🏫 Organizar rede pedagógica — Amélia Rodrigues/BA');
        $this->line('Ano vigente: '.$ano);
        $this->line('Instituições: '.implode(', ', array_map('strval', $instituicoes)));
        $this->line('Política: corrigir turmas existentes; não apagar notas nem matrículas ativas.');

        $resultado = (new AmeliaRodriguesBaOrganizarRedeService($this))->aplicar(
            instituicaoIds: $instituicoes,
            anoVigente: $ano,
            syncEscolas: !(bool) $this->option('sem-sync-escolas'),
            esvaziar2025: !(bool) $this->option('sem-vacuo-2025'),
            forcarEsvaziar2025: (bool) $this->option('force-esvaziar-2025'),
            gerarTurmasFaltantes: !(bool) $this->option('sem-turmas-novas'),
            dryRun: (bool) $this->option('dry-run'),
        );

        $this->newLine();
        $linhas = [
            ['Turmas EF — AC indevida removida', (string) $resultado->turmasEfAcRemovidas],
            ['Turmas curso AC — INEP corrigidas', (string) $resultado->turmasAcCorrigidas],
            ['Turmas — metadados/idades', (string) $resultado->turmasMetadadosCorrigidas],
        ];

        if ($resultado->continuidade?->anoVazio !== null) {
            $v = $resultado->continuidade->anoVazio;
            $linhas[] = ['Vácuo 2025 — turmas desativadas', (string) $v->turmasDesativadas];
            $linhas[] = ['Vácuo 2025 — matrículas desativadas', (string) $v->matriculasDesativadas];
        }

        $this->table(['Etapa', 'Resultado'], $linhas);

        foreach ($resultado->avisos as $aviso) {
            $this->line('• '.$aviso);
        }

        return self::SUCCESS;
    }
}
