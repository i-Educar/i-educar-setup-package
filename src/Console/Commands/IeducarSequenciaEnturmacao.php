<?php

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\GerarSequenciaEnturmacaoCursosSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

class IeducarSequenciaEnturmacao extends Command
{
    protected $signature = 'ieducar:sequencia-enturmacao
                            {--ano= : Ano letivo vigente (default: ano corrente)}
                            {--force-production : Permite execução em APP_ENV=production (use com extremo cuidado)}';

    protected $description = 'Garante a sequência de anos/séries para enturmação (infantil/fundamental) com base no ano anterior';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use homologação ou outro ambiente (ou --force-production).');

            return self::FAILURE;
        }

        $ano = $this->option('ano') ? (int) $this->option('ano') : now()->year;
        if ($ano < 1900 || $ano > 2500) {
            $this->error('--ano inválido.');

            return self::FAILURE;
        }

        $this->info('🔁 Gerando sequência de enturmação (infantil/fundamental)...');
        $this->line("Ano vigente: {$ano} (referência: " . ($ano - 1) . ')');

        $this->call('db:seed', [
            '--class' => GerarSequenciaEnturmacaoCursosSeeder::class,
            '--force' => true,
        ]);

        $this->info('✅ Sequência gerada/atualizada.');

        return self::SUCCESS;
    }
}

