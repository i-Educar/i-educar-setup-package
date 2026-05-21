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

        $configurator = new EducacaoInfantilConfigurator(
            padrao: $padrao,
            artisan: $this->artisan,
            anoCalendario: $anoTurmas,
            gerarTurmasAoFinal: false,
            desativarSeriesAoAplicar: false,
            anoLetivoUnico: true,
        );

        if ($reconfigurarSeries && !$dryRun) {
            $configurator->aplicar($instituicaoIds);
            $this->artisan?->line('Séries e vínculos do padrão garantidos; migração de turmas do ano '.$anoTurmas.' em seguida.');
        } elseif ($reconfigurarSeries) {
            $this->artisan?->line('(dry-run) Reconfiguração de séries/vínculos seria executada antes da migração de turmas.');
        }

        $migrador = new EducacaoInfantilTurmasMigrador($padrao, $this->artisan);
        $resultado = $migrador->migrarAnoVigente($instituicaoIds, $anoTurmas, $dryRun);

        if (!$dryRun) {
            $configurator->desativarSeriesLegadas($instituicaoIds, $anoTurmas);
            $configurator->gerarTurmasInfantilNosAnos($instituicaoIds, [$anoTurmas]);

            $this->artisan?->call('db:seed', [
                '--class' => GerarSequenciaEnturmacaoCursosSeeder::class,
                '--force' => true,
            ]);
        } else {
            $this->artisan?->line('(dry-run) Desativação de séries legadas, turmas faltantes e sequência não executados.');
        }

        return $resultado;
    }
}
