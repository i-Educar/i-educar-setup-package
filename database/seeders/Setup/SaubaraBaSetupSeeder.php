<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyAcademicYearStage;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacyGeneralConfiguration;
use App\Models\LegacyInstitution;
use App\Models\LegacyRoundingTable;
use App\Models\LegacySchool;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacyStageType;
use App\Models\LegacyValueRoundingTable;
use iEducar\Packages\BuritiSetup\SaubaraBa\SaubaraBaEducacaoInfantilConfigurator;
use iEducar\Packages\BuritiSetup\SaubaraBa\SaubaraBaMunicipalData;
use iEducar\Packages\BuritiSetup\SaubaraBa\SaubaraBaSchoolCsvSynchronizer;
use iEducar\Packages\BuritiSetup\Shared\GerarSequenciaEnturmacaoCursosSeeder;
use iEducar\Packages\BuritiSetup\Shared\MunicipalSetupSupport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Setup municipal Saubara/BA: identidade, regra avaliativa qualitativa (trimestre + recuperação por etapa),
 * Educação Infantil em 5 grupos (creche + pré-escola, 800 h / 200 dias), sequência de enturmação,
 * turmas por escola, módulo trimestral, perfis e AEE.
 *
 * Execução típica: `php artisan ieducar:setup saubara-ba` (idempotente; pode rerodar para corrigir infantil/turmas).
 */
class SaubaraBaSetupSeeder extends Seeder
{
    use MunicipalSetupSupport;

    private const USUARIO_CAD = 1;

    private const TIPO_NOTA_CONCEITUAL = 2;

    private const TIPO_PROGRESSAO_CONTINUADA = 1;

    private const TIPO_PRESENCA_POR_COMPONENTE = 2;

    public function run(): void
    {
        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        if ($envId !== null && $envId !== '') {
            $instituicoes = collect([(int) $envId]);
        } else {
            $instituicoes = LegacyInstitution::query()->pluck('cod_instituicao');
        }

        if ($instituicoes->isEmpty()) {
            $this->command?->warn('Nenhuma instituição encontrada. Cadastre a instituição antes do setup municipal.');

            return;
        }

        foreach ($instituicoes as $instituicaoId) {
            $id = (int) $instituicaoId;
            $this->aplicarIdentidadeInstituicao($id);
            $tabelaConceitosId = $this->garantirTabelaConceitosSaubara($id);
            $this->aplicarRegraAvaliacaoMunicipal($id, $tabelaConceitosId);
            $this->garantirModuloTrimestre($id);
        }

        $instIds = $instituicoes->map(fn ($v) => (int) $v)->values()->all();
        $instituicaoAlvoCsv = (int) $instituicoes->first();
        (new SaubaraBaSchoolCsvSynchronizer($this->command))->sync($instituicaoAlvoCsv);

        $this->runMunicipalStandardPostEscolasPipeline(withMunicipalAeeGeral: true);

        (new SaubaraBaEducacaoInfantilConfigurator($this->command))->aplicar($instIds);

        $this->call(GerarSequenciaEnturmacaoCursosSeeder::class);

        $this->call(SaubaraBaSmeApoioUsersSeeder::class);

        $this->aplicarDatasTrimestresCalendarioMunicipal($instIds);

        $this->command?->info(
            'Setup municipal Saubara/BA concluído (CSV, identidade, infantil 5 grupos, turmas, sequência, trimestre, perfis e AEE).'
        );
    }

    private function aplicarIdentidadeInstituicao(int $codInstituicao): void
    {
        $footer = sprintf(
            'Secretaria Municipal de Educação — %s | Prefeito(a): %s | Secretário(a) de Educação: %s (%s)',
            SaubaraBaMunicipalData::CIDADE,
            SaubaraBaMunicipalData::NOME_PREFEITO,
            SaubaraBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
            SaubaraBaMunicipalData::ATO_SECRETARIA
        );

        LegacyInstitution::query()->where('cod_instituicao', $codInstituicao)->update([
            'nm_instituicao' => SaubaraBaMunicipalData::NOME_INSTITUICAO,
            'orgao_regional' => SaubaraBaMunicipalData::ORGAO_REGIONAL,
            'cidade' => SaubaraBaMunicipalData::CIDADE,
            'ref_sigla_uf' => SaubaraBaMunicipalData::UF,
            'cep' => SaubaraBaMunicipalData::CEP,
            'nm_responsavel' => SaubaraBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
        ]);

        $cfg = LegacyGeneralConfiguration::query()->where('ref_cod_instituicao', $codInstituicao)->first();
        if ($cfg) {
            $cfg->update([
                'ieducar_entity_name' => SaubaraBaMunicipalData::NOME_INSTITUICAO,
                'ieducar_internal_footer' => $footer,
            ]);
        } else {
            LegacyGeneralConfiguration::query()->create([
                'ref_cod_instituicao' => $codInstituicao,
                'ieducar_entity_name' => SaubaraBaMunicipalData::NOME_INSTITUICAO,
                'ieducar_internal_footer' => $footer,
            ]);
        }
    }

    /**
     * Conceitos em escala interna 0–10 alinhada aos percentuais municipais:
     * I 0–25%, T 26–49%, A 50–74%, S 75–100%.
     */
    private function garantirTabelaConceitosSaubara(int $instituicaoId): int
    {
        $tabela = LegacyRoundingTable::query()->firstOrCreate(
            [
                'instituicao_id' => $instituicaoId,
                'nome' => SaubaraBaMunicipalData::NOME_TABELA_CONCEITOS,
            ],
            [
                'tipo_nota' => self::TIPO_NOTA_CONCEITUAL,
            ]
        );
        $tabela->update(['tipo_nota' => self::TIPO_NOTA_CONCEITUAL]);

        $conceitos = [
            ['nome' => 'I', 'descricao' => 'Insuficiente (0% a 25%)', 'min' => 0.0, 'max' => 2.5],
            ['nome' => 'T', 'descricao' => 'Transitório (26% a 49%)', 'min' => 2.501, 'max' => 4.999],
            ['nome' => 'A', 'descricao' => 'Aceitável (50% a 74%)', 'min' => 5.0, 'max' => 7.499],
            ['nome' => 'S', 'descricao' => 'Satisfatório (75% a 100%)', 'min' => 7.5, 'max' => 10.0],
        ];

        foreach ($conceitos as $row) {
            LegacyValueRoundingTable::query()->firstOrCreate(
                [
                    'tabela_arredondamento_id' => $tabela->id,
                    'nome' => $row['nome'],
                ],
                [
                    'descricao' => $row['descricao'],
                    'valor_minimo' => $row['min'],
                    'valor_maximo' => $row['max'],
                ]
            );
        }

        return (int) $tabela->id;
    }

    private function aplicarRegraAvaliacaoMunicipal(int $instituicaoId, int $tabelaConceitosId): void
    {
        $regra = LegacyEvaluationRule::query()
            ->where('instituicao_id', $instituicaoId)
            ->orderBy('id')
            ->first();

        if ($regra === null) {
            $this->command?->warn("Instituição {$instituicaoId}: nenhuma regra de avaliação encontrada; crie a regra padrão nas migrations/seed base.");

            return;
        }

        DB::table('modules.regra_avaliacao')
            ->where('id', $regra->id)
            ->where('instituicao_id', $instituicaoId)
            ->update([
                'nome' => SaubaraBaMunicipalData::NOME_REGRA_AVALIACAO,
                'tipo_nota' => self::TIPO_NOTA_CONCEITUAL,
                'tipo_progressao' => self::TIPO_PROGRESSAO_CONTINUADA,
                'tipo_presenca' => self::TIPO_PRESENCA_POR_COMPONENTE,
                'tabela_arredondamento_id' => $tabelaConceitosId,
                'tabela_arredondamento_id_conceitual' => $tabelaConceitosId,
                'formula_recuperacao_id' => null,
                'media' => SaubaraBaMunicipalData::MEDIA_APROVACAO,
                'porcentagem_presenca' => 75.0,
                'parecer_descritivo' => 0,
                'media_recuperacao' => SaubaraBaMunicipalData::MEDIA_APROVACAO,
                'tipo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_PER_STAGE,
                'tipo_calculo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_AVERAGE_SCORE,
                'media_recuperacao_paralela' => SaubaraBaMunicipalData::MEDIA_APROVACAO,
                'nota_maxima_geral' => 10,
                'nota_maxima_exame_final' => 10,
                'nota_minima_geral' => 0,
                'qtd_casas_decimais' => 1,
            ]);
    }

    private function garantirModuloTrimestre(int $instituicaoId): void
    {
        LegacyStageType::query()->firstOrCreate(
            [
                'ref_cod_instituicao' => $instituicaoId,
                'nm_tipo' => 'Trimestre',
                'num_etapas' => 3,
            ],
            [
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_cadastro' => now(),
                'descricao' => 'Períodos avaliativos trimestrais (rede municipal Saubara/BA).',
                'ativo' => 1,
            ]
        );

        LegacyStageType::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('nm_tipo', 'Trimestre')
            ->where('num_etapas', 3)
            ->update(['ativo' => 1]);
    }

    /**
     * Sobrescreve pmieducar.ano_letivo_modulo com as datas oficiais dos períodos I, II e III
     * (calendário municipal) para o ano {@see SaubaraBaMunicipalData::anoLetivoTrimestres()}.
     *
     * @param  array<int>  $codInstituicoes
     */
    private function aplicarDatasTrimestresCalendarioMunicipal(array $codInstituicoes): void
    {
        $ano = SaubaraBaMunicipalData::anoLetivoTrimestres();
        $periodos = SaubaraBaMunicipalData::periodosModuloMunicipal($ano);

        foreach ($codInstituicoes as $instituicaoId) {
            $modulo = LegacyStageType::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('nm_tipo', 'Trimestre')
                ->where('num_etapas', 3)
                ->where('ativo', 1)
                ->first();

            if ($modulo === null) {
                $this->command?->warn("Instituição {$instituicaoId}: módulo Trimestre (3 etapas) não encontrado; datas municipais não aplicadas.");

                continue;
            }

            $escolas = LegacySchool::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->get(['cod_escola']);

            foreach ($escolas as $escola) {
                LegacySchoolAcademicYear::query()->firstOrCreate(
                    [
                        'ref_cod_escola' => $escola->cod_escola,
                        'ano' => $ano,
                    ],
                    [
                        'ref_usuario_cad' => self::USUARIO_CAD,
                        'andamento' => LegacySchoolAcademicYear::IN_PROGRESS,
                        'ativo' => 1,
                    ]
                );

                $ealPk = $this->escolaAnoLetivoPk((int) $escola->cod_escola, $ano);
                if ($ealPk === null) {
                    $this->command?->warn(sprintf(
                        'Escola cod_escola=%s, ano %d: escola_ano_letivo sem `id`; trimestres municipais não aplicados (migrations / ConfiguracaoEscolarSeeder).',
                        $escola->cod_escola,
                        $ano
                    ));

                    continue;
                }

                foreach ($periodos as $p) {
                    LegacyAcademicYearStage::query()->updateOrCreate(
                        [
                            'ref_ano' => $ano,
                            'ref_ref_cod_escola' => $escola->cod_escola,
                            'sequencial' => $p['sequencial'],
                            'ref_cod_modulo' => $modulo->cod_modulo,
                        ],
                        [
                            'data_inicio' => $p['data_inicio'],
                            'data_fim' => $p['data_fim'],
                            'dias_letivos' => $p['dias_letivos'],
                            'escola_ano_letivo_id' => $ealPk,
                        ]
                    );
                }
            }
        }

        $this->command?->info("Datas dos trimestres municipais (ano {$ano}) aplicadas em ano_letivo_modulo.");
    }
}
