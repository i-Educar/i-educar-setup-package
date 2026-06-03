<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\DeficiencyType;
use App\Models\LegacyDeficiency;
use iEducar\Modules\Educacenso\Model\Deficiencias;
use iEducar\Modules\Educacenso\Model\Transtornos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Alinha cadastro.deficiencia aos códigos INEP (deficiência e transtorno) do Educacenso.
 */
final class DeficienciaTranstornoEducacensoSynchronizer
{
    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    public function sincronizar(): void
    {
        $this->sincronizarDeficiencias();
        $this->sincronizarTranstornos();
        $this->corrigirLegadoPorNome();

        DB::unprepared(
            "SELECT pg_catalog.setval(
                'cadastro.deficiencia_cod_deficiencia_seq',
                (SELECT COALESCE(MAX(cod_deficiencia), 0) + 1 FROM cadastro.deficiencia),
                false
            );"
        );

        $this->command?->info('[DeficienciaTranstornoEducacenso] Catálogo alinhado ao INEP (deficiências e transtornos).');
    }

    private function sincronizarDeficiencias(): void
    {
        foreach (Deficiencias::getDescriptiveValues() as $codInep => $nomeOficial) {
            if ($codInep === Deficiencias::OUTRAS) {
                continue;
            }

            $this->upsertDeficiencia($nomeOficial, (int) $codInep, null, DeficiencyType::DEFICIENCY);
        }

        $this->upsertDeficiencia('Outras deficiências', Deficiencias::OUTRAS, null, DeficiencyType::DEFICIENCY);
    }

    private function sincronizarTranstornos(): void
    {
        foreach (Transtornos::getDescriptiveValues() as $codInep => $nomeOficial) {
            if ($codInep === Transtornos::OUTROS) {
                continue;
            }

            $this->upsertDeficiencia($nomeOficial, null, (int) $codInep, DeficiencyType::DISORDER);
        }

        $this->upsertDeficiencia('Outros transtornos', null, Transtornos::OUTROS, DeficiencyType::DISORDER);
    }

    /**
     * Atualiza registros legados do seed padrão i-Educar para códigos/nomes INEP atuais.
     */
    private function corrigirLegadoPorNome(): void
    {
        $mapaDeficiencia = [
            'cegueira' => ['nome' => 'Cegueira', 'def' => Deficiencias::CEGUEIRA],
            'baixa visão' => ['nome' => 'Baixa visão', 'def' => Deficiencias::BAIXA_VISAO],
            'baixa visao' => ['nome' => 'Baixa visão', 'def' => Deficiencias::BAIXA_VISAO],
            'surdez' => ['nome' => 'Surdez', 'def' => Deficiencias::SURDEZ],
            'deficiência auditiva' => ['nome' => 'Deficiência auditiva', 'def' => Deficiencias::DEFICIENCIA_AUDITIVA],
            'deficiencia auditiva' => ['nome' => 'Deficiência auditiva', 'def' => Deficiencias::DEFICIENCIA_AUDITIVA],
            'surdocegueira' => ['nome' => 'Surdocegueira', 'def' => Deficiencias::SURDOCEGUEIRA],
            'deficiência física' => ['nome' => 'Deficiência física', 'def' => Deficiencias::DEFICIENCIA_FISICA],
            'deficiencia fisica' => ['nome' => 'Deficiência física', 'def' => Deficiencias::DEFICIENCIA_FISICA],
            'deficiência mental' => ['nome' => 'Deficiência intelectual', 'def' => Deficiencias::DEFICIENCIA_INTELECTUAL],
            'deficiencia mental' => ['nome' => 'Deficiência intelectual', 'def' => Deficiencias::DEFICIENCIA_INTELECTUAL],
            'deficiência múltipla' => ['nome' => 'Deficiência múltipla (informar no laudo)', 'def' => Deficiencias::OUTRAS],
            'deficiencia multipla' => ['nome' => 'Deficiência múltipla (informar no laudo)', 'def' => Deficiencias::OUTRAS],
            'autismo clássico' => ['nome' => 'Transtorno do espectro autista', 'def' => Deficiencias::TRANSTORNO_ESPECTRO_AUTISTA],
            'autismo classico' => ['nome' => 'Transtorno do espectro autista', 'def' => Deficiencias::TRANSTORNO_ESPECTRO_AUTISTA],
            'síndrome de asperger' => ['nome' => 'Transtorno do espectro autista', 'def' => Deficiencias::TRANSTORNO_ESPECTRO_AUTISTA],
            'sindrome de asperger' => ['nome' => 'Transtorno do espectro autista', 'def' => Deficiencias::TRANSTORNO_ESPECTRO_AUTISTA],
            'síndrome de rett' => ['nome' => 'Transtorno do espectro autista', 'def' => Deficiencias::TRANSTORNO_ESPECTRO_AUTISTA],
            'sindrome de rett' => ['nome' => 'Transtorno do espectro autista', 'def' => Deficiencias::TRANSTORNO_ESPECTRO_AUTISTA],
            'transtorno desintegrativo' => ['nome' => 'Transtorno do espectro autista', 'def' => Deficiencias::TRANSTORNO_ESPECTRO_AUTISTA],
            'altas habilidades' => ['nome' => 'Altas habilidades/Superdotação', 'def' => Deficiencias::ALTAS_HABILIDADES_SUPERDOTACAO],
        ];

        LegacyDeficiency::query()->each(function (LegacyDeficiency $row) use ($mapaDeficiencia): void {
            $chave = mb_strtolower(trim($row->nm_deficiencia));
            if (!isset($mapaDeficiencia[$chave])) {
                return;
            }

            $alvo = $mapaDeficiencia[$chave];
            $row->update([
                'nm_deficiencia' => $alvo['nome'],
                'deficiencia_educacenso' => $alvo['def'],
                'transtorno_educacenso' => null,
                'deficiency_type_id' => DeficiencyType::DEFICIENCY,
            ]);
        });

        $pendentes = LegacyDeficiency::query()
            ->where('deficiency_type_id', DeficiencyType::DEFICIENCY)
            ->whereNull('deficiencia_educacenso')
            ->count();

        if ($pendentes > 0) {
            $this->command?->warn("[DeficienciaTranstornoEducacenso] {$pendentes} deficiência(s) ainda sem código INEP — revise em Tipos > Deficiência.");
        }

        $transtornosSemCodigo = LegacyDeficiency::query()
            ->where('deficiency_type_id', DeficiencyType::DISORDER)
            ->whereNull('transtorno_educacenso')
            ->count();

        if ($transtornosSemCodigo > 0) {
            $this->command?->warn("[DeficienciaTranstornoEducacenso] {$transtornosSemCodigo} transtorno(s) ainda sem código INEP.");
        }
    }

    private function upsertDeficiencia(
        string $nome,
        ?int $deficienciaEducacenso,
        ?int $transtornoEducacenso,
        int $tipo,
    ): void {
        if ($deficienciaEducacenso !== null) {
            $existente = LegacyDeficiency::query()
                ->where('deficiencia_educacenso', $deficienciaEducacenso)
                ->first();
        } elseif ($transtornoEducacenso !== null) {
            $existente = LegacyDeficiency::query()
                ->where('transtorno_educacenso', $transtornoEducacenso)
                ->first();
        } else {
            $existente = LegacyDeficiency::query()
                ->whereRaw('upper(nm_deficiencia) = upper(?)', [$nome])
                ->first();
        }

        $payload = [
            'nm_deficiencia' => $nome,
            'deficiencia_educacenso' => $deficienciaEducacenso,
            'transtorno_educacenso' => $transtornoEducacenso,
            'deficiency_type_id' => $tipo,
            'desconsidera_regra_diferenciada' => false,
            'exigir_laudo_medico' => false,
        ];

        if ($existente !== null) {
            $existente->update($payload);

            return;
        }

        LegacyDeficiency::query()->create($payload);
    }
}
