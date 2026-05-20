<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Illuminate\Console\Command;

/**
 * Orquestra troca de padrão infantil: séries/vínculos + migração de turmas do ano + turmas faltantes.
 */
final class EducacaoInfantilPadraoService
{
    public function __construct(
        private readonly ?Command $artisan = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function aplicar(
        string $padrao,
        array $instituicaoIds,
        int $anoTurmas,
        bool $dryRun = false,
        bool $reconfigurarSeries = true,
    ): EducacaoInfantilMigracaoTurmasResultado {
        $padrao = EducacaoInfantilSetupPadrao::resolve($padrao);
        IeducarSetupContext::setEducacaoInfantilPadrao($padrao);

        $this->artisan?->info(sprintf(
            'Padrão alvo: %s (%s)',
            $padrao,
            EducacaoInfantilSetupPadrao::label($padrao)
        ));
        $this->artisan?->line("Ano letivo das turmas: {$anoTurmas}");

        if ($dryRun) {
            $this->artisan?->warn('Modo simulação (--dry-run): alterações de turma apenas listadas; séries não gravadas.');
        }

        if ($reconfigurarSeries && !$dryRun) {
            (new EducacaoInfantilConfigurator(
                padrao: $padrao,
                artisan: $this->artisan,
                anoCalendario: $anoTurmas,
                gerarTurmasAoFinal: false,
            ))->aplicar($instituicaoIds);
        } elseif ($reconfigurarSeries) {
            $this->artisan?->line('(dry-run) Reconfiguração de séries/vínculos seria executada antes da migração de turmas.');
        }

        $migrador = new EducacaoInfantilTurmasMigrador($padrao, $this->artisan);
        $resultado = $migrador->migrarAnoVigente($instituicaoIds, $anoTurmas, $dryRun);

        if (!$dryRun) {
            $configurator = new EducacaoInfantilConfigurator(
                padrao: $padrao,
                artisan: $this->artisan,
                anoCalendario: $anoTurmas,
                gerarTurmasAoFinal: false,
            );
            $configurator->gerarTurmasNosAnos([$anoTurmas]);

            $this->artisan?->call('db:seed', [
                '--class' => GerarSequenciaEnturmacaoCursosSeeder::class,
                '--force' => true,
            ]);
        } else {
            $this->artisan?->line('(dry-run) GerarTurmasSeeder e sequência de enturmação não executados.');
        }

        return $resultado;
    }
}
