<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Illuminate\Console\Command;

/**
 * Preparação EJA nas escolas municipais: curso, séries, vínculos, metadados e sequência — sem turmas.
 */
final class EjaSetupService
{
    public function __construct(
        private readonly ?Command $artisan = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function aplicar(
        array $instituicaoIds,
        EjaMunicipalConfig $config,
        string $padraoInfantil,
        int $anoLetivoMetadados,
        bool $dryRun = false,
        bool $aplicarMetadados = true,
        bool $aplicarSequencia = true,
    ): EjaSetupResultado {
        $resultado = new EjaSetupResultado;
        $padraoInfantil = EducacaoInfantilSetupPadrao::resolve($padraoInfantil);

        if ($instituicaoIds === []) {
            $this->artisan?->warn('EJA: nenhuma instituição alvo.');

            return $resultado;
        }

        $anosVinculos = $config->anosLetivos !== [] ? $config->anosLetivos : [$anoLetivoMetadados];

        $this->artisan?->info(sprintf(
            'EJA — curso «%s», %d série(s), anos %s (%d instituição(ões))…',
            $config->cursoNome,
            count($config->series),
            implode(', ', array_map('strval', $anosVinculos)),
            count($instituicaoIds)
        ));

        $resultado->preparacao = (new EjaPreparacaoService($this->artisan))->aplicar(
            instituicaoIds: $instituicaoIds,
            anosLetivos: $anosVinculos,
            nomeCurso: $config->cursoNome,
            series: $config->series,
            dryRun: $dryRun,
        );

        if ($aplicarMetadados) {
            $resultado->metadados = (new CadastroEscolarMetadadosService($this->artisan))->aplicar(
                instituicaoIds: $instituicaoIds,
                padraoInfantil: $padraoInfantil,
                anoLetivo: $anoLetivoMetadados,
                dryRun: $dryRun,
                aplicarInfantil: false,
                gruposMec: [CursoGrupoMec::EJA],
            );
        }

        if ($aplicarSequencia) {
            $catalogoEja = array_map(
                static fn (array $def) => [
                    'nm_serie' => (string) $def['nm_serie'],
                    'etapa_curso' => (int) $def['etapa_curso'],
                ],
                $config->series !== [] ? $config->series : EjaDefinicoes::seriesPadrao(),
            );

            $resultado->sequencia = (new SequenciaEnturmacaoRevisorService($this->artisan))->revisar(
                instituicaoIds: $instituicaoIds,
                padraoInfantil: $padraoInfantil,
                dryRun: $dryRun,
                gruposMec: [CursoGrupoMec::EJA],
                catalogoSeriesPorGrupo: [CursoGrupoMec::EJA => $catalogoEja],
            );
        }

        return $resultado;
    }
}
