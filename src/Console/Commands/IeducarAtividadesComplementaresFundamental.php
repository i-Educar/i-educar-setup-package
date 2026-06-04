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
 * Atividades complementares INEP no Ensino Fundamental (preparação de curso/regra e/ou turmas).
 */
class IeducarAtividadesComplementaresFundamental extends Command
{
    protected $signature = 'ieducar:atividades-complementares-ef
                            {--perfil=amelia-rodrigues-ba : Slug municipal com dados de AC (hoje: amelia-rodrigues-ba)}
                            {--apenas-preparacao : Curso EF, vínculos escola e regra por série/ano — sem turmas}
                            {--apenas-turmas : Só grava INEP nas turmas EF existentes}
                            {--anos= : Anos letivos separados por vírgula (padrão: perfil municipal ou ano corrente)}
                            {--dry-run : Simula sem gravar}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Prepara EF para AC INEP (curso/regra) e/ou aplica códigos nas turmas — sem criar turmas';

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

        if ($apenasPreparacao && $apenasTurmas) {
            $this->error('Use apenas uma das opções: --apenas-preparacao ou --apenas-turmas.');

            return self::FAILURE;
        }

        $executarPreparacao = !$apenasTurmas;
        $executarTurmas = !$apenasPreparacao;

        $this->info('🎯 Atividades complementares — Ensino Fundamental (INEP)');
        $this->line('Perfil: '.$perfil);
        $this->line('Anos: '.implode(', ', array_map('strval', $anos)));
        $this->line('Obrigatórias: '.AmeliaRodriguesBaAtividadesComplementaresFundamentalData::ROTULO_LINGUAGEM
            .' + '.AmeliaRodriguesBaAtividadesComplementaresFundamentalData::ROTULO_MATEMATICA);

        $servico = new AtividadesComplementaresFundamentalService($this);
        $flexiveis = AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesFlexiveisPorEscola();

        foreach ($flexiveis as $codEscola => $flex) {
            AmeliaRodriguesBaAtividadesComplementaresFundamentalData::validarFlexiveisEscola($flex, (int) $codEscola);
        }

        if ($executarPreparacao) {
            $this->newLine();
            $this->info('1/2 — Preparação (curso EF, escola–curso/série, regra avaliação por série/ano)');
            $prep = $servico->aplicarPreparacaoCursoInep(
                instituicaoIds: $instituicoes,
                anosLetivos: $anos,
                dryRun: $dryRun,
            );
            $this->table(
                ['Métrica', 'Qtd'],
                [
                    ['Cursos EF', (string) $prep->cursosFundamentalEncontrados],
                    ['Vínculos escola/curso', (string) $prep->escolaCursoGarantidos],
                    ['Vínculos escola/série', (string) $prep->escolaSerieGarantidos],
                    ['Regra avaliação/série/ano', (string) $prep->regrasSerieAnoGarantidas],
                ]
            );
            foreach ($prep->avisos as $aviso) {
                $this->warn($aviso);
            }
        }

        if ($executarTurmas) {
            $this->newLine();
            $this->info('2/2 — Turmas EF (tipo atendimento + códigos INEP; não cria turmas)');
            if ($dryRun) {
                $this->warn('Modo simulação: etapa de turmas não é simulada — execute sem --dry-run ou use --apenas-preparacao --dry-run.');

                return self::SUCCESS;
            }
            $qtd = $servico->aplicarNasTurmas(
                instituicaoIds: $instituicoes,
                atividadesObrigatorias: AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesObrigatoriasRede(),
                flexiveisPorEscola: $flexiveis,
                conjuntoFechadoRede: true,
                anosLetivos: $anos,
            );
            $this->line("Turmas atualizadas: {$qtd}");
        }

        if ($dryRun) {
            $this->warn('Modo simulação — nenhuma alteração gravada.');
        } else {
            $this->info('✅ Atividades complementares EF concluídas.');
        }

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

        return AmeliaRodriguesBaMunicipalData::ANOS_ATIVIDADES_COMPLEMENTARES_EF;
    }
}
