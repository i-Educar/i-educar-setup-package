<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\SeriesSufixoAnoLimpezaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Remove séries com sufixo no nome (ex.: «- 2026») que não possuem alunos matriculados.
 */
final class IeducarLimparSeriesSufixoAno extends Command
{
    protected $signature = 'ieducar:limpar-series-sufixo-ano
                            {--sufixo=- 2026 : Trecho obrigatório no nome da série (padrão: «- 2026»)}
                            {--dry-run : Lista o que seria removido, sem gravar}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Desativa séries cujo nome contém o sufixo informado e que estão sem alunos';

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

        $this->info('🧹 Limpeza de séries por sufixo no nome');
        $this->line('Sufixo: '.$sufixo);
        $this->line('Instituições: '.implode(', ', array_map('strval', $instituicoes)));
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
                ['Séries encontradas', (string) $resultado->seriesEncontradas],
                ['Séries removidas (desativadas)', (string) $resultado->seriesRemovidas],
                ['Ignoradas (com alunos)', (string) $resultado->seriesIgnoradasComAlunos],
                ['Turmas vazias desativadas', (string) $resultado->turmasDesativadas],
            ]
        );

        foreach ($resultado->removidas as $linha) {
            $this->line('  • '.$linha);
        }

        foreach ($resultado->avisos as $aviso) {
            $this->warn($aviso);
        }

        if (!$dryRun && $resultado->seriesRemovidas > 0) {
            $this->info('✅ Limpeza concluída.');
        } elseif ($resultado->seriesEncontradas === 0) {
            $this->line('Nenhuma série encontrada com o sufixo informado.');
        }

        return self::SUCCESS;
    }
}
