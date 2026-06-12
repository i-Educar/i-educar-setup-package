<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaAtividadesComplementaresFundamentalData;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaMunicipalData;
use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresFundamentalService;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Curso dedicado de Atividades Complementares (turmas multisseriadas; matrícula separada do EF).
 */
class IeducarAtividadesComplementaresFundamental extends Command
{
    protected $signature = 'ieducar:atividades-complementares-ef
                            {--perfil=amelia-rodrigues-ba : Slug municipal com dados de AC}
                            {--apenas-preparacao : Curso AC, faixas etárias e vínculos — sem turmas}
                            {--apenas-turmas : Só ajusta turmas do curso AC existentes}
                            {--limpar-ef : Remove AC indevida de turmas do Ensino Fundamental}
                            {--anos= : Anos letivos separados por vírgula}
                            {--dry-run : Simula sem gravar}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Prepara curso AC (multisseriado) e/ou ajusta turmas — não mistura AC no EF';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use --force-production.');

            return self::FAILURE;
        }

        $perfil = strtolower(trim((string) $this->option('perfil')));
        if ($perfil !== 'amelia-rodrigues-ba') {
            $this->error("Perfil «{$perfil}» sem dados de AC. Hoje só: amelia-rodrigues-ba.");

            return self::FAILURE;
        }

        $instituicoes = EducacaoInfantilInstituicaoResolver::ids();
        if ($instituicoes === []) {
            $this->error('Nenhuma instituição encontrada.');

            return self::FAILURE;
        }

        $anos = $this->resolverAnosLetivos();
        $dryRun = (bool) $this->option('dry-run');
        $apenasPreparacao = (bool) $this->option('apenas-preparacao');
        $apenasTurmas = (bool) $this->option('apenas-turmas');
        $limparEf = (bool) $this->option('limpar-ef');

        if ($apenasPreparacao && $apenasTurmas) {
            $this->error('Use apenas uma das opções: --apenas-preparacao ou --apenas-turmas.');

            return self::FAILURE;
        }

        $executarPreparacao = !$apenasTurmas;
        $executarTurmas = !$apenasPreparacao;

        $this->info('🎯 Atividades Complementares — curso dedicado (multisseriado)');
        $this->line('Perfil: '.$perfil);
        $this->line('Anos: '.implode(', ', array_map('strval', $anos)));
        $this->line('Faixas: '.implode(', ', array_column(
            AmeliaRodriguesBaAtividadesComplementaresFundamentalData::faixasEtarias(),
            'nm_serie'
        )));

        $servico = new AtividadesComplementaresFundamentalService($this);
        $flexiveis = AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesFlexiveisPorEscola();

        foreach ($flexiveis as $codEscola => $flex) {
            AmeliaRodriguesBaAtividadesComplementaresFundamentalData::validarFlexiveisEscola($flex, (int) $codEscola);
        }

        if ($executarPreparacao) {
            $this->newLine();
            $this->info('1 — Preparação (curso AC, faixas etárias, vínculos escola)');
            $prep = $servico->aplicarPreparacaoCursoInep(
                instituicaoIds: $instituicoes,
                anosLetivos: $anos,
                faixasEtarias: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::faixasEtarias(),
                nomeCursoAc: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::CURSO_NOME,
                dryRun: $dryRun,
            );
            $this->table(
                ['Métrica', 'Qtd'],
                [
                    ['Cursos AC', (string) $prep->cursosAcGarantidos],
                    ['Faixas etárias', (string) $prep->seriesAcGarantidas],
                    ['Escola/ano letivo', (string) $prep->escolaAnoLetivoGarantidos],
                    ['Escola/curso', (string) $prep->escolaCursoGarantidos],
                    ['Escola/série', (string) $prep->escolaSerieGarantidos],
                ]
            );
            foreach ($prep->avisos as $aviso) {
                $this->warn($aviso);
            }
        }

        if ($dryRun) {
            $this->warn('Modo simulação — nenhuma alteração gravada.');

            return self::SUCCESS;
        }

        if ($limparEf || $executarPreparacao) {
            $this->newLine();
            $this->info('Limpar AC indevida de turmas do Ensino Fundamental');
            $qtd = $servico->limparAcDeTurmasEnsinoFundamental($instituicoes, $anos);
            $this->line("Turmas EF corrigidas: {$qtd}");
        }

        if ($executarTurmas) {
            $this->newLine();
            $this->info('Ajustar turmas do curso AC (tipo 4 + INEP)');
            $qtd = $servico->aplicarNasTurmas(
                instituicaoIds: $instituicoes,
                atividadesObrigatorias: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesObrigatoriasRede(),
                flexiveisPorEscola: $flexiveis,
                conjuntoFechadoRede: true,
                anosLetivos: $anos,
            );
            $this->line("Turmas AC atualizadas: {$qtd}");
        }

        $this->info('✅ Atividades complementares concluídas.');

        return self::SUCCESS;
    }

    /**
     * @return list<int>
     */
    private function resolverAnosLetivos(): array
    {
        $opcao = $this->option('anos');
        if ($opcao !== null && $opcao !== '') {
            return array_values(array_unique(array_map('intval', array_filter(explode(',', (string) $opcao)))));
        }

        return AmeliaRodriguesBaMunicipalData::ANOS_ATIVIDADES_COMPLEMENTARES;
    }
}
