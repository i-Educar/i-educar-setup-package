<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

use Database\Seeders\ConfiguracaoEscolarSeeder;
use iEducar\Packages\BuritiSetup\Shared\AeePreparacaoService;
use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresFundamentalService;
use iEducar\Packages\BuritiSetup\Shared\CursosMunicipaisRevisorService;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilConfigurator;
use iEducar\Packages\BuritiSetup\Shared\IeducarSetupContext;
use Illuminate\Console\Command;

/**
 * Prepara a rede de Amélia Rodrigues para turmas AEE e curso AC dedicado — sem criar turmas.
 *
 * AC: curso «Atividades Complementares», faixas etárias multisseriadas, matrícula separada do EF.
 */
final class AmeliaRodriguesBaPreparacaoPedagogicaService
{
    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function aplicar(
        array $instituicaoIds,
        bool $sincronizarEscolasCsv = true,
        bool $garantirConfiguracaoEscolar = true,
        bool $dryRun = false,
    ): AmeliaRodriguesBaPreparacaoPedagogicaResultado {
        $resultado = new AmeliaRodriguesBaPreparacaoPedagogicaResultado;

        if ($instituicaoIds === []) {
            $this->command?->warn('[Preparação pedagógica Amélia] Nenhuma instituição alvo.');

            return $resultado;
        }

        if ($sincronizarEscolasCsv && !$dryRun) {
            $instituicaoCsv = (int) $instituicaoIds[0];
            $resultado->escolasCsvSincronizadas = (new AmeliaRodriguesBaSchoolCsvSynchronizer($this->command))
                ->sync($instituicaoCsv);
        }

        if ($garantirConfiguracaoEscolar && !$dryRun && class_exists(ConfiguracaoEscolarSeeder::class)) {
            $this->command?->info('[Preparação pedagógica Amélia] ConfiguracaoEscolarSeeder (cursos BNCC base)…');
            (new ConfiguracaoEscolarSeeder)->setCommand($this->command)->run();
        }

        $this->command?->info('[Preparação pedagógica Amélia] 1/4 — Revisão de cursos (nomes e duplicatas)');
        $resultado->cursos = (new CursosMunicipaisRevisorService($this->command))
            ->revisar($instituicaoIds, $dryRun);

        $anoInfantil = AmeliaRodriguesBaMunicipalData::ANO_VIGENTE;
        $this->command?->info(sprintf(
            '[Preparação pedagógica Amélia] 2/4 — Educação Infantil (padrão %s, ano %d)',
            IeducarSetupContext::educacaoInfantilPadrao(),
            $anoInfantil
        ));
        if (!$dryRun) {
            (new EducacaoInfantilConfigurator(
                padrao: IeducarSetupContext::educacaoInfantilPadrao(),
                artisan: $this->command,
                anoCalendario: $anoInfantil,
            ))->aplicar($instituicaoIds);
        }

        $anos = AmeliaRodriguesBaMunicipalData::anosPreparacaoPedagogica();
        $this->command?->info('[Preparação pedagógica Amélia] 3/4 — AEE (curso/série/vínculos em todas as escolas)');
        $resultado->aee = (new AeePreparacaoService($this->command))
            ->aplicar($instituicaoIds, $anos, $dryRun);

        $this->command?->info('[Preparação pedagógica Amélia] 4/4 — Curso Atividades Complementares (faixas etárias)');
        $this->command?->line(sprintf(
            '  Faixas: %s | INEP obrigatórias: %s + %s | Artes/Esportes no cadastro da turma.',
            implode(', ', array_column(AmeliaRodriguesBaAtividadesComplementaresFundamentalData::faixasEtarias(), 'nm_serie')),
            AmeliaRodriguesBaAtividadesComplementaresFundamentalData::ROTULO_LINGUAGEM,
            AmeliaRodriguesBaAtividadesComplementaresFundamentalData::ROTULO_MATEMATICA
        ));

        $servicoAc = new AtividadesComplementaresFundamentalService($this->command);
        $resultado->acFundamental = $servicoAc->aplicarPreparacaoCursoInep(
            instituicaoIds: $instituicaoIds,
            anosLetivos: $anos,
            faixasEtarias: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::faixasEtarias(),
            nomeCursoAc: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::CURSO_NOME,
            dryRun: $dryRun,
        );

        if (!$dryRun) {
            $servicoAc->limparAcDeTurmasEnsinoFundamental($instituicaoIds, $anos);
        }

        if ($dryRun) {
            $this->command?->warn('[Preparação pedagógica Amélia] Modo simulação — nenhuma alteração gravada.');
        } else {
            $this->command?->info('[Preparação pedagógica Amélia] Estrutura pronta para cadastro na intranet.');
            $this->command?->line('  AC: Escola → Turmas → Novo | curso «'.AmeliaRodriguesBaAtividadesComplementaresFundamentalData::CURSO_NOME.'»');
            $this->command?->line('  Marcar Multisseriada; tipo de atendimento: somente Atividade complementar (4)');
            $this->command?->line('  Vincular faixa(s) etária(s) na tabela «Séries da turma»; horários e dias livres por escola');
            $this->command?->line('  Matrícula AC separada da regular (EF) — ver guia de matrícula dupla');
        }

        return $resultado;
    }
}
