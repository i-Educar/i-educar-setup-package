<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Illuminate\Console\Command;
use Illuminate\Database\Seeder;

/**
 * Passos comuns de cadastro escolar após {@see ConfiguracaoEscolarSeeder} / {@see SeederMaster}:
 * padrão infantil, metadados (idades, Educacenso, vínculos) e sequência de enturmação.
 *
 * Usado por {@see MunicipalSetupSupport} e {@see \iEducar\Packages\BuritiSetup\Console\Commands\IeducarSetup}.
 */
final class SetupCadastroComumService
{
    public function __construct(
        private readonly ?Command $artisan = null,
        private readonly ?Seeder $seederHost = null,
    ) {}

    /**
     * @param  array<int>|null  $instituicaoIds
     */
    public function aplicar(
        ?array $instituicaoIds = null,
        ?int $anoLetivo = null,
        bool $aplicarInfantil = true,
    ): CadastroEscolarMetadadosResultado {
        $ids = $instituicaoIds ?? EducacaoInfantilInstituicaoResolver::ids();
        if ($ids === []) {
            $this->artisan?->warn('Cadastro comum: nenhuma instituição alvo.');

            return new CadastroEscolarMetadadosResultado;
        }

        $ano = $anoLetivo ?? (int) date('Y');
        $padrao = IeducarSetupContext::educacaoInfantilPadrao();

        $this->artisan?->info(sprintf(
            'Cadastro escolar comum (ano %d, infantil %s)…',
            $ano,
            EducacaoInfantilSetupPadrao::label($padrao)
        ));

        if ($aplicarInfantil) {
            (new EducacaoInfantilConfigurator(
                padrao: $padrao,
                artisan: $this->artisan,
                anoCalendario: $ano,
            ))->aplicar($ids);
        }

        $resultado = (new CadastroEscolarMetadadosService($this->artisan))->aplicar(
            instituicaoIds: $ids,
            padraoInfantil: $padrao,
            anoLetivo: $ano,
            dryRun: false,
            aplicarInfantil: false,
        );

        (new SequenciaEnturmacaoRevisorService($this->artisan))->revisar(
            instituicaoIds: $ids,
            padraoInfantil: $padrao,
            dryRun: false,
            gruposMec: [CursoGrupoMec::INFANTIL, CursoGrupoMec::FUNDAMENTAL],
        );

        $this->executarGerarSequenciaEnturmacao($ano);

        return $resultado;
    }

    private function executarGerarSequenciaEnturmacao(int $ano): void
    {
        if ($this->seederHost !== null) {
            $this->seederHost->call(GerarSequenciaEnturmacaoCursosSeeder::class, false, ['ano' => $ano]);

            return;
        }

        $seeder = new GerarSequenciaEnturmacaoCursosSeeder;
        if ($this->artisan !== null) {
            $seeder->setCommand($this->artisan);
        }
        $seeder->run(['ano' => $ano]);
    }
}
