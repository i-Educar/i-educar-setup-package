<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\CadastroEscolarMetadadosService;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilSetupPadrao;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Preenche idades, Educacenso e vínculos escola/série/turma em rede já em funcionamento.
 */
class IeducarCadastroMetadados extends Command
{
    protected $signature = 'ieducar:cadastro-metadados
                            {--infantil=bercario-g1-g5 : Padrão infantil (bercario-g1-g5 ou bncc-4-etapas)}
                            {--ano= : Ano letivo de referência (padrão: ano corrente)}
                            {--sem-infantil : Não reconfigura infantil (só metadados em séries/turmas existentes)}
                            {--dry-run : Simula sem gravar}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Preenche metadados escolares (idade/faixa etária, Educacenso, vínculos) em cidade já em funcionamento';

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

        $this->info('📋 Cadastro escolar — metadados e vínculos');
        $this->line('Padrão infantil: '.EducacaoInfantilSetupPadrao::label($padrao));
        $this->line('Ano letivo: '.$ano);
        $this->line('Instituições: '.implode(', ', array_map('strval', $instituicoes)));

        $resultado = (new CadastroEscolarMetadadosService($this))->aplicar(
            instituicaoIds: $instituicoes,
            padraoInfantil: $padrao,
            anoLetivo: $ano,
            dryRun: $dryRun,
            aplicarInfantil: !(bool) $this->option('sem-infantil'),
        );

        $this->newLine();
        $this->table(
            ['Métrica', 'Quantidade'],
            [
                ['Séries atualizadas (idade/Educacenso)', (string) $resultado->seriesAtualizadas],
                ['Turmas atualizadas (etapa Educacenso)', (string) $resultado->turmasAtualizadas],
                ['Cursos atualizados', (string) $resultado->cursosAtualizados],
                ['Vínculos escola/série', (string) $resultado->escolaSerieAtualizados],
                ['Vínculos escola/curso', (string) $resultado->escolaCursoAtualizados],
                ['Anos letivos escola garantidos', (string) $resultado->anosLetivosEscolaGarantidos],
            ]
        );

        if ($resultado->seriesSemCatalogo > 0) {
            $this->warn(sprintf(
                '%d série(s) sem metadados no catálogo — ver avisos abaixo.',
                $resultado->seriesSemCatalogo
            ));
        }

        foreach ($resultado->avisos as $aviso) {
            $this->warn($aviso);
        }

        if ($dryRun) {
            $this->warn('Modo simulação — nenhuma alteração gravada.');
        } else {
            $this->info('✅ Metadados aplicados.');
        }

        return self::SUCCESS;
    }
}
