<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilSetupPadrao;
use iEducar\Packages\BuritiSetup\Shared\EnsinoMedioSetupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Séries, vínculos escola-série, disciplinas BNCC, metadados e sequência de enturmação do Ensino Médio.
 *
 * No fluxo padrão ({@see IeducarSetup}) o Ensino Médio é criado apenas como curso; este comando
 * completa a etapa quando a rede passar a ofertar o médio.
 */
final class IeducarEnsinoMedio extends Command
{
    protected $signature = 'ieducar:ensino-medio
                            {--infantil=bercario-g1-g5 : Padrão infantil (só para resolver metadados de séries equivalentes)}
                            {--ano= : Ano letivo de referência para vínculos (padrão: ano corrente)}
                            {--sem-sequencia : Não revisa sequência de enturmação série→série}
                            {--dry-run : Simula metadados/sequência (não executa ConfiguracaoEscolarSeeder)}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Complementa Ensino Médio: séries BNCC, vínculos, disciplinas, metadados e sequência de enturmação';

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

        $ano = $this->option('ano') !== null && $this->option('ano') !== ''
            ? (int) $this->option('ano')
            : (int) date('Y');

        $instituicoes = EducacaoInfantilInstituicaoResolver::ids();
        if ($instituicoes === []) {
            $this->error('Nenhuma instituição encontrada.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $this->info('🎓 Ensino Médio — complemento de cadastro escolar');
        $this->line('Ano letivo: '.$ano);
        $this->line('Instituições: '.implode(', ', array_map('strval', $instituicoes)));

        $resultado = (new EnsinoMedioSetupService($this))->aplicar(
            instituicaoIds: $instituicoes,
            padraoInfantil: $padrao,
            anoLetivo: $ano,
            dryRun: $dryRun,
            aplicarSequencia: !(bool) $this->option('sem-sequencia'),
        );

        $this->newLine();
        $this->table(
            ['Métrica', 'Quantidade'],
            [
                ['ConfiguracaoEscolar (séries/vínculos)', $resultado->configuracaoEscolarExecutada ? 'executado' : ($dryRun ? 'dry-run' : '—')],
                ['Séries atualizadas (metadados)', (string) $resultado->metadados->seriesAtualizadas],
                ['Cursos atualizados', (string) $resultado->metadados->cursosAtualizados],
                ['Vínculos escola/série', (string) $resultado->metadados->escolaSerieAtualizados],
            ]
        );

        if ($resultado->sequencia !== null) {
            foreach ($resultado->sequencia->cursosAdotados as $linha) {
                $this->line('  • '.$linha);
            }
            $this->line('Ligações série→série: '.$resultado->sequencia->ligacoesCriadas);
            foreach ($resultado->sequencia->avisos as $aviso) {
                $this->warn($aviso);
            }
        }

        if ($dryRun) {
            $this->warn('Modo simulação — complemento do seeder escolar não foi executado.');
        } else {
            $this->info('✅ Ensino Médio complementado.');
        }

        return self::SUCCESS;
    }
}
