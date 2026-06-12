<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\SeriesSufixoAnoLimpezaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Remove turmas e séries com sufixo no nome (ex.: «- 2026») sem alunos matriculados.
 *
 * Turmas geradas pelo setup seguem «{série} - {ano}» em nm_turma; séries canônicas costumam
 * não trazer o ano no nm_serie.
 */
final class IeducarLimparSeriesSufixoAno extends Command
{
    protected $signature = 'ieducar:limpar-series-sufixo-ano
                            {--sufixo=- 2026 : Trecho obrigatório no nome (padrão: «- 2026»)}
                            {--dry-run : Lista o que seria removido, sem gravar}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Desativa turmas e séries cujo nome contém o sufixo informado e que estão sem alunos';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use --force-production.');

            return self::FAILURE;
        }

        $sufixo = trim((string) $this->option('sufixo'));
        if ($sufixo === '') {
            $this->error('Informe --sufixo (ex.: «- 2026»).');

            return self::FAILURE;
        }

        $instituicoes = EducacaoInfantilInstituicaoResolver::ids();
        if ($instituicoes === []) {
            $this->error('Nenhuma instituição encontrada.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $this->info('🧹 Limpeza por sufixo no nome (turmas e séries)');
        $this->line('Sufixo: '.$sufixo);
        $this->line('Instituições: '.implode(', ', array_map('strval', $instituicoes)));
        $this->line('Alvo principal: turmas com nm_turma contendo o sufixo (ex.: «5º ano - 2026»).');
        if ($dryRun) {
            $this->warn('Modo simulação — nenhuma alteração será gravada.');
        }

        $resultado = (new SeriesSufixoAnoLimpezaService($this))->aplicar(
            sufixoNome: $sufixo,
            dryRun: $dryRun,
            instituicaoIds: $instituicoes,
        );

        $this->newLine();
        $this->table(
            ['Métrica', 'Quantidade'],
            [
                ['Turmas encontradas', (string) $resultado->turmasEncontradas],
                ['Turmas desativadas', (string) $resultado->turmasDesativadas],
                ['Turmas ignoradas (com alunos)', (string) $resultado->turmasIgnoradasComAlunos],
                ['Séries encontradas', (string) $resultado->seriesEncontradas],
                ['Séries desativadas', (string) $resultado->seriesRemovidas],
                ['Séries ignoradas (com alunos)', (string) $resultado->seriesIgnoradasComAlunos],
            ]
        );

        foreach ($resultado->removidas as $linha) {
            $this->line('  • '.$linha);
        }

        foreach ($resultado->avisos as $aviso) {
            $this->warn($aviso);
        }

        $totalEncontrados = $resultado->turmasEncontradas + $resultado->seriesEncontradas;
        $totalRemovidos = $resultado->turmasDesativadas + $resultado->seriesRemovidas;

        if (!$dryRun && $totalRemovidos > 0) {
            $this->info('✅ Limpeza concluída.');
        } elseif ($totalEncontrados === 0) {
            $this->line('Nenhuma turma nem série encontrada com o sufixo informado.');
        }

        return self::SUCCESS;
    }
}
