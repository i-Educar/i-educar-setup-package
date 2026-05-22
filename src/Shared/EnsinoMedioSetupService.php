<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Database\Seeders\ConfiguracaoEscolarSeeder;
use Illuminate\Console\Command;
use Illuminate\Database\Seeder;

/**
 * Complemento do Ensino Médio (séries, vínculos, disciplinas BNCC, metadados e sequência),
 * após o fluxo padrão ter criado apenas o curso.
 */
final class EnsinoMedioSetupService
{
    public function __construct(
        private readonly ?Command $artisan = null,
        private readonly ?Seeder $seederHost = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function aplicar(
        array $instituicaoIds,
        string $padraoInfantil,
        int $anoLetivo,
        bool $dryRun = false,
        bool $aplicarSequencia = true,
    ): EnsinoMedioSetupResultado {
        $resultado = new EnsinoMedioSetupResultado;
        $padraoInfantil = EducacaoInfantilSetupPadrao::resolve($padraoInfantil);

        if ($instituicaoIds === []) {
            $this->artisan?->warn('Ensino Médio: nenhuma instituição alvo.');

            return $resultado;
        }

        $this->artisan?->info(sprintf(
            'Ensino Médio — séries, vínculos e disciplinas (ano %d, %d instituição(ões))…',
            $anoLetivo,
            count($instituicaoIds)
        ));

        if (!$dryRun) {
            $this->executarComplementoConfiguracaoEscolar();
            $resultado->configuracaoEscolarExecutada = true;
        } else {
            $this->artisan?->line('  [dry-run] Complemento ConfiguracaoEscolarSeeder não executado.');
        }

        $metadados = (new CadastroEscolarMetadadosService($this->artisan))->aplicar(
            instituicaoIds: $instituicaoIds,
            padraoInfantil: $padraoInfantil,
            anoLetivo: $anoLetivo,
            dryRun: $dryRun,
            aplicarInfantil: false,
            gruposMec: [CursoGrupoMec::MEDIO],
        );
        $resultado->metadados = $metadados;

        if ($aplicarSequencia) {
            $sequencia = (new SequenciaEnturmacaoRevisorService($this->artisan))->revisar(
                instituicaoIds: $instituicaoIds,
                padraoInfantil: $padraoInfantil,
                dryRun: $dryRun,
                gruposMec: [CursoGrupoMec::MEDIO],
            );
            $resultado->sequencia = $sequencia;
        }

        return $resultado;
    }

    private function executarComplementoConfiguracaoEscolar(): void
    {
        $seeder = new ConfiguracaoEscolarSeeder;
        if ($this->artisan !== null) {
            $seeder->setCommand($this->artisan);
        } elseif ($this->seederHost?->command !== null) {
            $seeder->setCommand($this->seederHost->command);
        }

        $seeder->complementarEnsinoMedio();
    }
}
