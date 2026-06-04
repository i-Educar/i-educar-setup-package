<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\CadastroEscolarMetadadosService;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilSetupPadrao;
use iEducar\Packages\BuritiSetup\Shared\IeducarSetupContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Ajusta idades de referência nas séries e etapa Educacenso nas turmas do ano vigente.
 */
class IeducarIdadesReferencia extends Command
{
    protected $signature = 'ieducar:idades-referencia
                            {--infantil= : Padrão infantil (padrão: contexto/env)}
                            {--ano= : Ano letivo vigente (padrão: IEDUCAR_ANO_VIGENTE ou ano corrente)}
                            {--dry-run : Simula sem gravar}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Preenche idade esperada nas séries e etapa Educacenso nas turmas do ano vigente';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use --force-production.');

            return self::FAILURE;
        }

        try {
            $padrao = EducacaoInfantilSetupPadrao::resolve(
                $this->option('infantil') ?: IeducarSetupContext::educacaoInfantilPadrao()
            );
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $ano = $this->resolverAnoVigente();
        $instituicoes = EducacaoInfantilInstituicaoResolver::ids();
        if ($instituicoes === []) {
            $this->error('Nenhuma instituição encontrada.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $this->info('📐 Idades de referência e Educacenso (turmas)');
        $this->line('Padrão infantil: '.EducacaoInfantilSetupPadrao::label($padrao));
        $this->line('Ano vigente: '.$ano);
        $this->line('Instituições: '.implode(', ', array_map('strval', $instituicoes)));

        $resultado = (new CadastroEscolarMetadadosService($this))->aplicarIdadesReferenciaAnoVigente(
            instituicaoIds: $instituicoes,
            padraoInfantil: $padrao,
            anoLetivo: $ano,
            dryRun: $dryRun,
        );

        $this->newLine();
        $this->table(
            ['Métrica', 'Quantidade'],
            [
                ['Séries atualizadas (idade/faixa)', (string) $resultado->seriesAtualizadas],
                ['Turmas atualizadas (etapa Educacenso)', (string) $resultado->turmasAtualizadas],
                ['Séries sem catálogo', (string) $resultado->seriesSemCatalogo],
                ['Cursos atualizados', (string) $resultado->cursosAtualizados],
            ]
        );

        foreach ($resultado->avisos as $aviso) {
            $this->warn($aviso);
        }

        if ($dryRun) {
            $this->warn('Modo simulação — nenhuma alteração gravada.');
        } else {
            $this->info('✅ Idades de referência aplicadas no ano '.$ano.'.');
        }

        return self::SUCCESS;
    }

    private function resolverAnoVigente(): int
    {
        $opcao = $this->option('ano');
        if ($opcao !== null && $opcao !== '') {
            return (int) $opcao;
        }

        $env = env('IEDUCAR_ANO_VIGENTE');

        return $env !== null && $env !== '' ? (int) $env : (int) date('Y');
    }
}
