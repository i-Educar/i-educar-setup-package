<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilSetupPadrao;
use iEducar\Packages\BuritiSetup\Shared\EjaDefinicoes;
use iEducar\Packages\BuritiSetup\Shared\EjaMunicipalConfig;
use iEducar\Packages\BuritiSetup\Shared\EjaMunicipalProfileResolver;
use iEducar\Packages\BuritiSetup\Shared\EjaSetupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;

/**
 * Curso EJA (modalidade 3), séries Educacenso, vínculos escola–curso/série, metadados e sequência — sem turmas.
 */
final class IeducarEja extends Command
{
    protected $signature = 'ieducar:eja
                            {--perfil= : Slug municipal com dados EJA (omitir = padrão nacional)}
                            {--infantil=bercario-g1-g5 : Padrão infantil (metadados/sequência)}
                            {--ano= : Ano letivo de referência para metadados (padrão: ano corrente)}
                            {--anos= : Anos letivos para vínculos escola (vírgula); padrão: perfil ou --ano}
                            {--sem-metadados : Só curso, séries e vínculos (sem metadados Educacenso)}
                            {--sem-sequencia : Não revisa sequência de enturmação série→série}
                            {--dry-run : Simula sem gravar}
                            {--force-production : Permite em APP_ENV=production}';

    protected $description = 'Prepara EJA nas escolas municipais: curso, séries, vínculos, metadados e sequência (sem turmas)';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use --force-production.');

            return self::FAILURE;
        }

        try {
            $padrao = EducacaoInfantilSetupPadrao::resolve(
                $this->option('infantil') ?: env('IEDUCAR_SETUP_INFANTIL_PADRAO')
            );
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $perfil = $this->option('perfil');
        $perfil = is_string($perfil) && trim($perfil) !== '' ? strtolower(trim($perfil)) : null;

        try {
            $config = EjaMunicipalProfileResolver::resolve($perfil);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $config = $this->aplicarAnosLetivosNaConfig($config);

        $anoMetadados = $this->option('ano') !== null && $this->option('ano') !== ''
            ? (int) $this->option('ano')
            : (int) date('Y');

        $instituicoes = EducacaoInfantilInstituicaoResolver::ids();
        if ($instituicoes === []) {
            $this->error('Nenhuma instituição encontrada.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        $this->info('📚 EJA — preparação escolar (sem turmas)');
        $this->line('Curso: '.$config->cursoNome);
        if ($perfil !== null) {
            $this->line('Perfil: '.$perfil);
        } else {
            $this->line('Perfil: padrão nacional ('.EjaDefinicoes::CURSO_NOME.')');
        }
        $this->line('Séries: '.implode(', ', array_column($config->series, 'nm_serie')));
        $this->line('Anos vínculos: '.implode(', ', array_map('strval', $config->anosLetivos)));
        $this->line('Ano metadados: '.$anoMetadados);
        $this->line('Instituições: '.implode(', ', array_map('strval', $instituicoes)));

        $resultado = (new EjaSetupService($this))->aplicar(
            instituicaoIds: $instituicoes,
            config: $config,
            padraoInfantil: $padrao,
            anoLetivoMetadados: $anoMetadados,
            dryRun: $dryRun,
            aplicarMetadados: !(bool) $this->option('sem-metadados'),
            aplicarSequencia: !(bool) $this->option('sem-sequencia'),
        );

        $this->newLine();
        $this->table(
            ['Métrica', 'Quantidade'],
            [
                ['Cursos EJA', (string) $resultado->preparacao->cursosEjaGarantidos],
                ['Séries EJA', (string) $resultado->preparacao->seriesEjaGarantidas],
                ['Vínculos escola/curso', (string) $resultado->preparacao->escolaCursoGarantidos],
                ['Vínculos escola/série', (string) $resultado->preparacao->escolaSerieGarantidos],
                ['Regra avaliação/série/ano', (string) $resultado->preparacao->regrasSerieAnoGarantidas],
                ['Séries metadados', $resultado->metadados !== null ? (string) $resultado->metadados->seriesAtualizadas : '—'],
            ]
        );

        if ($resultado->sequencia !== null) {
            foreach ($resultado->sequencia->cursosAdotados as $linha) {
                $this->line('  • '.$linha);
            }
            $this->line('Ligações série→série: '.$resultado->sequencia->ligacoesCriadas);
            foreach ($resultado->sequencia->avisos as $aviso) {
                $this->warn($aviso);
            }
        }

        foreach ($resultado->preparacao->avisos as $aviso) {
            $this->warn($aviso);
        }

        if ($dryRun) {
            $this->warn('Modo simulação — nenhuma alteração gravada.');
        } else {
            $this->info('✅ EJA preparada. Cadastre turmas na intranet (Escola → Turmas → Novo).');
        }

        return self::SUCCESS;
    }

    private function aplicarAnosLetivosNaConfig(EjaMunicipalConfig $config): EjaMunicipalConfig
    {
        $anosOpt = $this->option('anos');
        if (is_string($anosOpt) && trim($anosOpt) !== '') {
            $anos = array_values(array_unique(array_map('intval', array_filter(
                array_map('trim', explode(',', $anosOpt)),
                fn ($v) => $v !== '' && is_numeric($v)
            ))));
            sort($anos);

            return new EjaMunicipalConfig(
                cursoNome: $config->cursoNome,
                series: $config->series,
                anosLetivos: $anos,
            );
        }

        if ($config->anosLetivos !== []) {
            return $config;
        }

        $ano = $this->option('ano') !== null && $this->option('ano') !== ''
            ? (int) $this->option('ano')
            : (int) date('Y');

        return new EjaMunicipalConfig(
            cursoNome: $config->cursoNome,
            series: $config->series,
            anosLetivos: [$ano],
        );
    }
}
