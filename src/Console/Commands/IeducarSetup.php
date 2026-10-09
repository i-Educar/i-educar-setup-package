<?php

namespace iEducar\Packages\BuritiSetup\Console\Commands;

use App\Models\LegacyCourse;
use App\Models\LegacyGrade;
use App\Models\LegacySchool;
use Database\Seeders\SeederMaster;
use iEducar\Packages\BuritiSetup\IeducarSetupProfiles;
use iEducar\Packages\BuritiSetup\Database\Seeders\Setup\CidadeModeloSeeder;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilInstituicaoResolver;
use iEducar\Packages\BuritiSetup\Shared\EducacaoInfantilSetupPadrao;
use iEducar\Packages\BuritiSetup\Shared\IeducarSetupContext;
use iEducar\Packages\BuritiSetup\Shared\SetupCadastroComumService;
use iEducar\Packages\BuritiSetup\Shared\SetupOnWrongDatabase;
use iEducar\Packages\BuritiSetup\Shared\SetupPosExecucaoService;
use iEducar\Packages\BuritiSetup\Shared\SetupTenantGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;

class IeducarSetup extends Command
{
    protected $signature = 'ieducar:setup
                            {cidade-uf=default-br : Slug cidade-UF (ex.: default-br, itamari-ba, formosa-do-rio-preto-ba, saubara-ba, central-ba, tanquinho-ba, taperoa-ba, jaguaripe-ba, amelia-rodrigues-ba, milagres-ba, muniz-ferreira-ba)}
                            {--skip-master : Não executa o SeederMaster (apenas os seeders municipais do perfil)}
                            {--infantil= : Padrão infantil: bercario-g1-g5 (padrão, 6 etapas) ou bncc-4-etapas; alias: grupos-5-creche-pre}
                            {--skip-auditoria : Não executa a auditoria de cursos/fluxo ao final}
                            {--skip-tipo-boletim : Não define tipo_boletim nas turmas ao final}
                            {--auditoria-sem-corrigir : Auditoria final apenas relata problemas (sem correção automática)}
                            {--dry-run : Simula auditoria e tipo_boletim sem gravar alterações}
                            {--ano= : Ano letivo para auditoria e tipo_boletim (padrão: ano corrente)}
                            {--database= : Conexão do município. No multi-tenant precisa ser a do slug}
                            {--force-production : Permite execução em APP_ENV=production (use com extremo cuidado)}';

    protected $description = 'Configura o i-Educar por perfil cidade-UF: padrão nacional (default-br) + rotinas municipais opcionais';

    public function handle(): int
    {
        if (App::environment('production') && !(bool) $this->option('force-production')) {
            $this->error('Comando recusado em APP_ENV=production. Use homologação ou outro ambiente (ou --force-production).');

            return self::FAILURE;
        }

        $cidadeUf = strtolower(trim((string) $this->argument('cidade-uf')));
        $profiles = IeducarSetupProfiles::all();

        if (!isset($profiles[$cidadeUf])) {
            $this->error("❌ Perfil desconhecido: {$cidadeUf}");
            $this->line('Perfis disponíveis: ' . implode(', ', IeducarSetupProfiles::slugs()));

            return 1;
        }

        $profile = $profiles[$cidadeUf];
        IeducarSetupProfiles::setActiveSlug($cidadeUf);

        try {
            $connection = SetupTenantGuard::pin($cidadeUf);
        } catch (SetupOnWrongDatabase $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        try {
            $padraoInfantil = EducacaoInfantilSetupPadrao::resolve(
                $this->option('infantil') ?: env('IEDUCAR_SETUP_INFANTIL_PADRAO')
            );
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            $this->line('Slugs disponíveis: '.implode(', ', EducacaoInfantilSetupPadrao::slugsAceitos()));

            return self::FAILURE;
        }

        IeducarSetupContext::setEducacaoInfantilPadrao($padraoInfantil);
        IeducarSetupContext::setEnsinoMedioApenasCursoNoFluxoPadrao(true);

        $this->info('🚀 Iniciando configuração automática do i-Educar...');
        $this->line("📍 Perfil: {$profile['label']} ({$cidadeUf})");
        $this->line('👶 Educação Infantil: '.EducacaoInfantilSetupPadrao::label($padraoInfantil).' ('.$padraoInfantil.')');
        if (!empty($profile['description'])) {
            $this->line('   ' . $profile['description']);
        }
        Log::channel('daily')->info('Iniciando execução do comando ieducar:setup', [
            'cidade_uf' => $cidadeUf,
            'label' => $profile['label'],
        ]);

        $startTime = microtime(true);

        $extra = $profile['extra_seeders'] ?? [];
        $skipMaster = (bool) $this->option('skip-master');
        $cidadeModelo = $cidadeUf === SetupTenantGuard::SLUG_PADRAO_NACIONAL;
        $steps = ($cidadeModelo ? 1 : 0) + ($skipMaster ? 0 : 1) + count($extra);
        if ($steps === 0) {
            $this->warn('Nada a executar (skip-master sem seeders municipais).');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($steps);
        $bar->start();

        try {
            if ($cidadeModelo) {
                $this->call('db:seed', SetupTenantGuard::seed(CidadeModeloSeeder::class, $connection));
                $bar->advance();
            }

            if (!$skipMaster) {
                $this->call('db:seed', SetupTenantGuard::seed(SeederMaster::class, $connection));
                // Infantil (padrão), metadados (idades/Educacenso/vínculos) e sequência de enturmação — comum a novas cidades.
                (new SetupCadastroComumService($this))->aplicar(
                    instituicaoIds: EducacaoInfantilInstituicaoResolver::ids(),
                );
                $bar->advance();
                Log::channel('daily')->info('SeederMaster executado com sucesso', ['cidade_uf' => $cidadeUf]);
            }

            foreach ($extra as $seederClass) {
                $this->call('db:seed', SetupTenantGuard::seed($seederClass, $connection));
                $bar->advance();
                Log::channel('daily')->info('Seeder municipal executado', [
                    'cidade_uf' => $cidadeUf,
                    'seeder' => $seederClass,
                ]);
            }
        } catch (\Exception $e) {
            $this->error('❌ Erro na configuração: ' . $e->getMessage());
            Log::channel('daily')->error('Erro no setup', ['exception' => $e, 'cidade_uf' => $cidadeUf]);

            return 1;
        }

        $bar->finish();
        $this->newLine();

        $executionTime = round(microtime(true) - $startTime, 2);

        $this->exibirRelatorio($executionTime);

        $anoPosExecucao = $this->option('ano') !== null && $this->option('ano') !== ''
            ? (int) $this->option('ano')
            : (int) date('Y');

        (new SetupPosExecucaoService($this))->aplicar(
            instituicaoIds: EducacaoInfantilInstituicaoResolver::ids(),
            anoLetivo: $anoPosExecucao,
            executarAuditoria: !(bool) $this->option('skip-auditoria'),
            corrigirAuditoria: !(bool) $this->option('auditoria-sem-corrigir'),
            executarTipoBoletim: !(bool) $this->option('skip-tipo-boletim'),
            dryRun: (bool) $this->option('dry-run'),
        );

        return 0;
    }

    private function exibirRelatorio(float $executionTime): void
    {
        try {
            $schools = LegacySchool::count();
            $courses = LegacyCourse::count();
            $grades = LegacyGrade::count();

            $infantil = LegacyGrade::whereHas('course', fn ($q) => $q->where('nm_curso', 'Educação Infantil'))->count();
            $fundamental = LegacyGrade::whereHas('course', fn ($q) => $q->where('nm_curso', 'Ensino Fundamental'))->count();
            $medio = LegacyGrade::whereHas('course', fn ($q) => $q->where('nm_curso', 'Ensino Médio'))->count();

            $this->info('✅ Configuração concluída com sucesso!');
            $this->line('----------------------------------------');
            $this->line("🏫 Escolas configuradas:   {$schools}");
            $this->line("📘 Cursos criados:         {$courses}");
            $this->line("📚 Séries cadastradas:     {$grades}");
            $this->line('');
            $this->line("   ➡ Educação Infantil:    {$infantil}");
            $this->line("   ➡ Ensino Fundamental:   {$fundamental}");
            $this->line("   ➡ Ensino Médio:         {$medio}");
            $this->line('----------------------------------------');
            $this->line("⏱ Tempo total de execução: {$executionTime} segundos");
            $this->line('Setup concluído. Revise turmas, cadastro Educacenso e relatórios antes de matricular.');

            Log::channel('daily')->info('Relatório final', [
                'schools' => $schools,
                'courses' => $courses,
                'grades' => $grades,
                'infantil' => $infantil,
                'fundamental' => $fundamental,
                'medio' => $medio,
                'execution_time' => $executionTime,
            ]);
        } catch (\Exception $e) {
            $this->error('❌ Erro ao gerar relatório final: ' . $e->getMessage());
            Log::channel('daily')->error('Erro ao gerar relatório final', ['exception' => $e]);
        }
    }
}
