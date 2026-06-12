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
 * Prepara a rede de Amélia Rodrigues para cadastro de turmas AEE e AC no EF — sem criar turmas.
 *
 * Política AC EF (4 componentes por turma, quando cadastrada):
 * - 31016 Linguagens e 31001 Matemática (obrigatórias)
 * - 1 Artes + 1 Esportes (escola escolhe no cadastro da turma; catálogo em
 *   {@see AmeliaRodriguesBaAtividadesComplementaresFundamentalData})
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

        $this->command?->info('[Preparação pedagógica Amélia] 4/4 — Ensino Fundamental para AC INEP');
        $this->command?->line(sprintf(
            '  Obrigatórias: %s + %s | Artes/Esportes: escola escolhe (%d + %d códigos no catálogo).',
            AmeliaRodriguesBaAtividadesComplementaresFundamentalData::ROTULO_LINGUAGEM,
            AmeliaRodriguesBaAtividadesComplementaresFundamentalData::ROTULO_MATEMATICA,
            count(AmeliaRodriguesBaAtividadesComplementaresFundamentalData::catalogoArtesInep()),
            count(AmeliaRodriguesBaAtividadesComplementaresFundamentalData::catalogoEsportesInep())
        ));

        $resultado->acFundamental = (new AtividadesComplementaresFundamentalService($this->command))
            ->aplicarPreparacaoCursoInep(
                instituicaoIds: $instituicaoIds,
                anosLetivos: $anos,
                dryRun: $dryRun,
            );

        if ($dryRun) {
            $this->command?->warn('[Preparação pedagógica Amélia] Modo simulação — nenhuma alteração gravada.');
        } else {
            $this->command?->info('[Preparação pedagógica Amélia] Estrutura pronta para cadastro de turmas na intranet.');
            $this->command?->line('  Turma EF + AC: Escola → Turmas → Novo | curso Ensino Fundamental + série');
            $this->command?->line('  Tipo de atendimento (Censo): Curricular (0) + Atividade complementar (4)');
            $this->command?->line(sprintf(
                '  AC INEP obrigatórias: %s e %s; escolha 1 Artes + 1 Esportes no cadastro da turma.',
                AmeliaRodriguesBaAtividadesComplementaresFundamentalData::ROTULO_LINGUAGEM,
                AmeliaRodriguesBaAtividadesComplementaresFundamentalData::ROTULO_MATEMATICA
            ));
            $this->command?->line('  Turno, horários, etapas do ano e componentes curriculares BNCC: preencher na mesma tela.');
        }

        return $resultado;
    }
}
