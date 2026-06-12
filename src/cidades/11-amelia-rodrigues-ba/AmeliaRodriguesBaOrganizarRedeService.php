<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

use iEducar\Packages\BuritiSetup\IeducarSetupProfiles;
use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresFundamentalService;
use iEducar\Packages\BuritiSetup\Shared\CadastroEscolarMetadadosService;
use iEducar\Packages\BuritiSetup\Shared\ContinuidadeLetivaMunicipalService;
use iEducar\Packages\BuritiSetup\Shared\CursoGrupoMec;
use iEducar\Packages\BuritiSetup\Shared\DeficienciaTranstornoEducacensoSynchronizer;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\IeducarSetupContext;
use iEducar\Packages\BuritiSetup\Shared\SequenciaEnturmacaoRevisorService;
use Illuminate\Console\Command;

/**
 * Orquestra a padronização pedagógica da rede (ano vigente): estrutura, continuidade, correção de turmas
 * existentes — sem apagar notas, matrículas ativas nem histórico.
 */
final class AmeliaRodriguesBaOrganizarRedeService
{
    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function aplicar(
        array $instituicaoIds,
        int $anoVigente = AmeliaRodriguesBaMunicipalData::ANO_VIGENTE,
        bool $syncEscolas = true,
        bool $esvaziar2025 = true,
        bool $forcarEsvaziar2025 = false,
        bool $gerarTurmasFaltantes = true,
        bool $dryRun = false,
    ): AmeliaRodriguesBaOrganizarRedeResultado {
        $resultado = new AmeliaRodriguesBaOrganizarRedeResultado;

        if ($instituicaoIds === []) {
            $resultado->avisos[] = 'Nenhuma instituição alvo.';

            return $resultado;
        }

        IeducarSetupProfiles::setActiveSlug('amelia-rodrigues-ba');
        $padraoInfantil = IeducarSetupContext::educacaoInfantilPadrao();

        $this->etapa('1/7 — Escolas (CSV) e regras pedagógicas / calendário '.$anoVigente);
        if ($syncEscolas && !$dryRun) {
            (new AmeliaRodriguesBaSchoolCsvSynchronizer($this->command))
                ->sync((int) $instituicaoIds[0]);
        }
        (new AmeliaRodriguesBaRegrasCalendarioService($this->command))
            ->aplicar($instituicaoIds, $anoVigente, $dryRun);

        $this->etapa('2/7 — Preparação AEE + curso AC (vínculos; não cria turmas)');
        (new AmeliaRodriguesBaPreparacaoPedagogicaService($this->command))->aplicar(
            instituicaoIds: $instituicaoIds,
            sincronizarEscolasCsv: false,
            garantirConfiguracaoEscolar: false,
            dryRun: $dryRun,
        );

        $anosEsvaziar = $esvaziar2025 ? AmeliaRodriguesBaMunicipalData::ANOS_LETIVOS_VAZIOS : [];

        $this->etapa('3/7 — Continuidade letiva (encerra anos anteriores; preserva dados)');
        $resultado->continuidade = (new ContinuidadeLetivaMunicipalService($this->command))->aplicar(
            instituicaoIds: $instituicaoIds,
            padraoInfantil: $padraoInfantil,
            anoVigente: $anoVigente,
            anosLetivos: AmeliaRodriguesBaMunicipalData::ANOS_LETIVOS_CONTINUIDADE,
            gerarTurmasAnosAnteriores: $gerarTurmasFaltantes && !$dryRun,
            dryRun: $dryRun,
            anosEsvaziar: $anosEsvaziar,
            forcarEsvaziarAnos: $forcarEsvaziar2025,
        );
        array_push($resultado->avisos, ...$resultado->continuidade->avisos);

        if (!$dryRun) {
            $this->etapa('4/7 — Deficiências e transtornos (padrão INEP)');
            (new DeficienciaTranstornoEducacensoSynchronizer($this->command))->sincronizar();

            $servicoAc = new AtividadesComplementaresFundamentalService($this->command);

            $this->etapa('5/7 — AC: limpar EF indevido e corrigir turmas do curso AC');
            $resultado->turmasEfAcRemovidas = $servicoAc->limparAcDeTurmasEnsinoFundamental(
                instituicaoIds: $instituicaoIds,
                anosLetivos: [$anoVigente],
            );
            $resultado->turmasAcCorrigidas = $servicoAc->aplicarNasTurmas(
                instituicaoIds: $instituicaoIds,
                atividadesObrigatorias: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesObrigatoriasRede(),
                flexiveisPorEscola: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesFlexiveisPorEscola(),
                conjuntoFechadoRede: true,
                anosLetivos: [$anoVigente],
            );

            $this->etapa('6/7 — Idades de referência e Educacenso nas turmas de '.$anoVigente);
            $meta = (new CadastroEscolarMetadadosService($this->command))->aplicarIdadesReferenciaAnoVigente(
                instituicaoIds: $instituicaoIds,
                padraoInfantil: $padraoInfantil,
                anoLetivo: $anoVigente,
                dryRun: false,
            );
            $resultado->turmasMetadadosCorrigidas = $meta->turmasAtualizadas;

            $this->etapa('7/7 — Sequência de enturmação (infantil + fundamental)');
            (new SequenciaEnturmacaoRevisorService($this->command))->revisar(
                instituicaoIds: $instituicaoIds,
                padraoInfantil: $padraoInfantil,
                dryRun: false,
                gruposMec: [CursoGrupoMec::INFANTIL, CursoGrupoMec::FUNDAMENTAL],
            );
        } else {
            $this->command?->warn('Modo simulação: etapas 4–7 não executadas (alteram turmas/cadastros).');
        }

        $resultado->avisos[] = 'Turmas EF: apenas escolarização regular; AC no curso dedicado com turma multisseriada.';
        $resultado->avisos[] = 'Horários e dias das turmas AC são definidos por cada escola (não padronizados na rede).';

        $this->command?->info('✅ Organização pedagógica da rede concluída.');

        return $resultado;
    }

    /**
     * @return list<int>
     */
    public static function instituicoesAlvo(): array
    {
        return EducacaoInfantilInstituicaoResolver::ids();
    }

    private function etapa(string $titulo): void
    {
        $this->command?->newLine();
        $this->command?->info($titulo);
    }
}
