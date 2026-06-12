<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaPreparacaoPedagogicaService;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Habilita cadastro de turmas AEE e AC (EF) em toda a rede — sem criar turmas.
 */
final class IeducarPreparacaoPedagogicaAmelia extends Command
{
    protected $signature = 'ieducar:preparacao-pedagogica-amelia
                            {--sync-escolas : Sincroniza escolas do CSV municipal antes}
                            {--com-configuracao-escolar : Executa ConfiguracaoEscolarSeeder antes (pesado)}
                            {--dry-run : Simula sem gravar}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Amélia Rodrigues: revisa cursos, habilita AEE e EF/AC em todas as escolas (sem turmas)';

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

        $this->info('Preparação pedagógica — Amélia Rodrigues/BA (AEE + AC EF, sem turmas)');

        $resultado = (new AmeliaRodriguesBaPreparacaoPedagogicaService($this))->aplicar(
            instituicaoIds: $instituicoes,
            sincronizarEscolasCsv: (bool) $this->option('sync-escolas'),
            garantirConfiguracaoEscolar: (bool) $this->option('com-configuracao-escolar'),
            dryRun: (bool) $this->option('dry-run'),
        );

        $this->newLine();
        $this->table(
            ['Etapa', 'Resumo'],
            [
                ['Escolas CSV', (string) $resultado->escolasCsvSincronizadas],
                ['Cursos revisados', (string) ($resultado->cursos?->nomesNormalizados ?? 0).' nome(s); '
                    .($resultado->cursos?->cursosDesativados ?? 0).' duplicata(s) desativada(s)'],
                ['AEE escola/curso', (string) ($resultado->aee?->escolaCursoGarantidos ?? 0)],
                ['EF escola/curso (AC)', (string) ($resultado->acFundamental?->escolaCursoGarantidos ?? 0)],
                ['EF regra/série/ano', (string) ($resultado->acFundamental?->regrasSerieAnoGarantidas ?? 0)],
            ]
        );

        return self::SUCCESS;
    }
}
