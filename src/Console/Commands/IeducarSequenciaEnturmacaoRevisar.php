<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilSetupPadrao;
use iEducar\Packages\BuritiSetup\Shared\SequenciaEnturmacaoRevisorService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Revisa sequência de enturmação nos cursos adotados do padrão (infantil, fundamental, médio).
 */
class IeducarSequenciaEnturmacaoRevisar extends Command
{
    protected $signature = 'ieducar:sequencia-enturmacao-revisar
                            {--infantil=bercario-g1-g5 : Padrão infantil para curso/séries adotados}
                            {--dry-run : Simula sem gravar}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Revisa sequência de enturmação (cursos equivalentes MEC → curso adotado do padrão setup)';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use --force-production.');

            return self::FAILURE;
        }

        try {
            $padrao = EducacaoInfantilSetupPadrao::resolve(
                $this->option('infantil') ?: env('IEDUCAR_SETUP_INFANTIL_PADRAO')
            );
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $instituicoes = EducacaoInfantilInstituicaoResolver::ids();
        if ($instituicoes === []) {
            $this->error('Nenhuma instituição encontrada.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $this->info('🔁 Revisão da sequência de enturmação (padrão setup / MEC)');
        $this->line('Padrão infantil: '.EducacaoInfantilSetupPadrao::label($padrao));

        $resultado = (new SequenciaEnturmacaoRevisorService($this))->revisar(
            instituicaoIds: $instituicoes,
            padraoInfantil: $padrao,
            dryRun: $dryRun,
        );

        $this->newLine();
        foreach ($resultado->cursosAdotados as $linha) {
            $this->line('  • '.$linha);
        }

        $this->line('Ligações série→série garantidas: '.$resultado->ligacoesCriadas);

        foreach ($resultado->avisos as $aviso) {
            $this->warn($aviso);
        }

        if ($dryRun) {
            $this->warn('Modo simulação — nenhuma alteração gravada.');
        } else {
            $this->info('✅ Sequência revisada.');
        }

        return self::SUCCESS;
    }
}
