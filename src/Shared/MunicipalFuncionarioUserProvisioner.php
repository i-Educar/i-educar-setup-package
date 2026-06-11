<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCity;
use App\Models\LegacyEmployee;
use App\Models\LegacyIndividual;
use App\Models\LegacyMaritalStatus;
use App\Models\LegacyPerson;
use App\Models\LegacyPhone;
use App\Models\LegacySchool;
use App\Models\LegacyUser;
use App\Models\LegacyUserSchool;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Cria ou atualiza funcionário + usuário i-Educar a partir de dados municipais (CPF = login/senha).
 */
final class MunicipalFuncionarioUserProvisioner
{
    private const USUARIO_CAD = 1;

    /**
     * @param array{
     *   nome: string,
     *   nascimento: string,
     *   sexo: string,
     *   cpf: string,
     *   mae?: string,
     *   pai?: string,
     *   estado_civil?: string,
     *   naturalidade?: string,
     *   email?: string,
     *   celular?: string
     * } $dados
     * @param list<int> $instituicaoIds
     * @param list<int> $escolaIds
     */
    /**
     * @return bool true se funcionário/usuário foi criado agora; false se já existia (apenas sincronizado).
     */
    public function upsert(
        array $dados,
        int $tipoUsuarioId,
        array $instituicaoIds,
        array $escolaIds = [],
        ?int $escolaAtualId = null,
    ): bool {
        $cpfDigits = preg_replace('/\D/', '', $dados['cpf']);
        if ($cpfDigits === null || $cpfDigits === '') {
            return false;
        }

        $matricula = $cpfDigits;
        $cpfInt = (int) $cpfDigits;
        $senhaPlana = $cpfDigits;

        $employee = LegacyEmployee::query()->where('matricula', $matricula)->first();
        if ($employee !== null) {
            $personId = (int) $employee->ref_cod_pessoa_fj;
            $this->sincronizarPessoaExistente($personId, $dados);
            $this->garantirFisica($personId, $dados, $cpfInt);
            if (!empty($dados['email'])) {
                $employee->update(['email' => $dados['email']]);
            }
            $this->vincularUsuarioInstituicoes($personId, $instituicaoIds, $tipoUsuarioId);
            $this->vincularEscolas($personId, $escolaIds, $escolaAtualId);

            return false;
        }

        $personId = LegacyIndividual::query()->where('cpf', $cpfInt)->value('idpes');
        $personId = $personId !== null ? (int) $personId : $this->resolverIdpesOrfaoPessoa($dados);

        if ($personId === null) {
            $person = LegacyPerson::create([
                'nome' => $dados['nome'],
                'tipo' => 'F',
                'situacao' => 'A',
                'origem_gravacao' => 'M',
                'operacao' => 'I',
                'email' => $dados['email'] ?? null,
            ]);
            $personId = (int) $person->getKey();
        }

        $this->garantirFisica($personId, $dados, $cpfInt);

        LegacyEmployee::create([
            'ref_cod_pessoa_fj' => $personId,
            'matricula' => $matricula,
            'senha' => Hash::make($senhaPlana),
            'ativo' => 1,
            'force_reset_password' => true,
            'email' => $dados['email'] ?? null,
        ]);

        $this->vincularUsuarioInstituicoes($personId, $instituicaoIds, $tipoUsuarioId);
        $this->vincularEscolas($personId, $escolaIds, $escolaAtualId);

        return true;
    }

    /**
     * @param list<array{cod_escola?: int, nome_escola?: string, inep?: string|int}> $escolas
     * @return list<int>
     */
    public function resolverEscolaIds(array $escolas): array
    {
        $ids = [];

        foreach ($escolas as $spec) {
            $id = $this->resolverUmaEscola($spec);
            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param array{cod_escola?: int, nome_escola?: string, inep?: string|int} $spec
     */
    public function resolverUmaEscola(array $spec): ?int
    {
        if (!empty($spec['cod_escola'])) {
            $cod = (int) $spec['cod_escola'];

            return LegacySchool::query()->where('cod_escola', $cod)->where('ativo', 1)->exists()
                ? $cod
                : null;
        }

        if (!empty($spec['inep'])) {
            $inep = preg_replace('/\D/', '', (string) $spec['inep']);
            if ($inep !== null && $inep !== '') {
                $id = DB::table('modules.educacenso_cod_escola as ece')
                    ->join('pmieducar.escola as e', 'e.cod_escola', '=', 'ece.cod_escola')
                    ->where('ece.cod_escola_inep', $inep)
                    ->where('e.ativo', 1)
                    ->value('e.cod_escola');

                if ($id !== null) {
                    return (int) $id;
                }
            }
        }

        $nome = trim((string) ($spec['nome_escola'] ?? ''));
        if ($nome === '') {
            return null;
        }

        $id = DB::table('pmieducar.escola as e')
            ->join('cadastro.pessoa as p', 'p.idpes', '=', 'e.ref_idpes')
            ->join('cadastro.juridica as j', 'j.idpes', '=', 'p.idpes')
            ->where('e.ativo', 1)
            ->where(function ($q) use ($nome) {
                $like = '%' . mb_strtoupper($nome) . '%';
                $q->whereRaw('upper(j.fantasia) like ?', [$like])
                    ->orWhereRaw('upper(p.nome) like ?', [$like]);
            })
            ->orderBy('e.cod_escola')
            ->value('e.cod_escola');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @param list<int> $escolaIds
     */
    public function instituicaoIdsDasEscolas(array $escolaIds): array
    {
        if ($escolaIds === []) {
            return [];
        }

        return LegacySchool::query()
            ->whereIn('cod_escola', $escolaIds)
            ->where('ativo', 1)
            ->pluck('ref_cod_instituicao')
            ->map(fn ($v) => (int) $v)
            ->unique()
            ->values()
            ->all();
    }

    public function resolveTipoUsuarioId(string $nomePerfil): ?int
    {
        $id = DB::table('pmieducar.tipo_usuario')
            ->where('nm_tipo', $nomePerfil)
            ->where('ativo', 1)
            ->value('cod_tipo_usuario');

        return $id !== null ? (int) $id : null;
    }

    /**
     * Atualiza cadastro.pessoa quando o Excel/planilha municipal diverge (usuário já existente).
     *
     * @param array{nome: string, email?: string} $dados
     */
    private function sincronizarPessoaExistente(int $personId, array $dados): void
    {
        $person = LegacyPerson::query()->find($personId);
        if ($person === null) {
            return;
        }

        $updates = [];
        $nomeNovo = trim($dados['nome']);
        if ($nomeNovo !== '' && mb_strtoupper((string) $person->nome) !== mb_strtoupper($nomeNovo)) {
            $updates['nome'] = $nomeNovo;
        }

        $email = trim((string) ($dados['email'] ?? ''));
        if ($email !== '' && (string) $person->email !== $email) {
            $updates['email'] = $email;
        }

        if ($updates !== []) {
            $person->update($updates);
        }
    }

    /**
     * @param array{email?: string} $dados
     */
    private function resolverIdpesOrfaoPessoa(array $dados): ?int
    {
        $email = trim((string) ($dados['email'] ?? ''));
        if ($email === '') {
            return null;
        }

        $idpes = DB::table('cadastro.pessoa as p')
            ->where('p.email', $email)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('cadastro.fisica as f')
                    ->whereColumn('f.idpes', 'p.idpes');
            })
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('portal.funcionario as fn')
                    ->whereColumn('fn.ref_cod_pessoa_fj', 'p.idpes');
            })
            ->value('p.idpes');

        return $idpes !== null ? (int) $idpes : null;
    }

    /**
     * @param array{
     *   nome: string,
     *   nascimento: string,
     *   sexo: string,
     *   mae?: string,
     *   pai?: string,
     *   estado_civil?: string,
     *   naturalidade?: string,
     *   celular?: string
     * } $dados
     */
    private function garantirFisica(int $personId, array $dados, int $cpfInt): void
    {
        LegacyIndividual::query()->updateOrCreate(
            ['idpes' => $personId],
            array_filter([
                'idpes' => $personId,
                'data_nasc' => $this->parseDate($dados['nascimento']),
                'sexo' => strtoupper(substr(trim($dados['sexo'] ?? 'M'), 0, 1)) === 'F' ? 'F' : 'M',
                'cpf' => $cpfInt,
                'nome_mae' => $dados['mae'] ?? null,
                'nome_pai' => $dados['pai'] ?? null,
                'ideciv' => $this->resolveEstadoCivilId($dados['estado_civil'] ?? null),
                'idmun_nascimento' => $this->resolveNaturalidadeIdmun($dados['naturalidade'] ?? null),
                'ativo' => 1,
                'zona_localizacao_censo' => 1,
            ], static fn ($v) => $v !== null)
        );

        $cel = $this->parseCelular($dados['celular'] ?? null);
        if ($cel !== null) {
            LegacyPhone::query()->updateOrCreate(
                ['idpes' => $personId, 'tipo' => 3],
                [
                    'idpes' => $personId,
                    'tipo' => 3,
                    'ddd' => $cel['ddd'],
                    'fone' => $cel['fone'],
                    'idpes_cad' => self::USUARIO_CAD,
                ]
            );
        }
    }

    /**
     * @param list<int> $instituicaoIds
     */
    private function vincularUsuarioInstituicoes(int $personId, array $instituicaoIds, int $tipoUsuarioId): void
    {
        foreach ($instituicaoIds as $instituicaoId) {
            LegacyUser::query()->updateOrCreate(
                ['cod_usuario' => $personId, 'ref_cod_instituicao' => $instituicaoId],
                [
                    'cod_usuario' => $personId,
                    'ref_cod_instituicao' => $instituicaoId,
                    'ref_funcionario_cad' => self::USUARIO_CAD,
                    'ref_cod_tipo_usuario' => $tipoUsuarioId,
                    'data_cadastro' => now(),
                    'ativo' => 1,
                ]
            );
        }
    }

    /**
     * @param list<int> $escolaIds
     */
    private function vincularEscolas(int $personId, array $escolaIds, ?int $escolaAtualId): void
    {
        if ($escolaIds === []) {
            return;
        }

        $atual = $escolaAtualId ?? $escolaIds[0];

        foreach ($escolaIds as $codEscola) {
            LegacyUserSchool::query()->updateOrCreate(
                [
                    'ref_cod_usuario' => $personId,
                    'ref_cod_escola' => $codEscola,
                ],
                [
                    'ref_cod_usuario' => $personId,
                    'ref_cod_escola' => $codEscola,
                    'escola_atual' => $codEscola === $atual ? 1 : 0,
                ]
            );
        }
    }

    private function parseDate(string $value): Carbon
    {
        $value = preg_replace('#/+#', '/', str_replace('|', '/', trim($value))) ?? trim($value);

        return Carbon::createFromFormat('d/m/Y', $value)->startOfDay();
    }

    private function resolveEstadoCivilId(?string $descricao): ?int
    {
        $descricao = trim((string) $descricao);
        if ($descricao === '') {
            return null;
        }

        $needle = mb_strtoupper($descricao);
        $id = LegacyMaritalStatus::query()
            ->whereRaw('upper(descricao) like ?', ['%' . $needle . '%'])
            ->value('ideciv');

        if ($id !== null) {
            return (int) $id;
        }

        $map = [
            'SOLTEIR' => '%SOLTEIR%',
            'CASAD' => '%CASAD%',
            'DIVORCI' => '%DIVORCI%',
            'VIÚV' => '%VIU%',
            'VIUV' => '%VIU%',
            'UNIÃO' => '%UNIAO%',
            'UNIAO' => '%UNIAO%',
            'ESTÁVEL' => '%ESTAVEL%',
            'ESTAVEL' => '%ESTAVEL%',
        ];
        foreach ($map as $key => $like) {
            if (str_contains($needle, $key)) {
                $id = LegacyMaritalStatus::query()->whereRaw('upper(descricao) like ?', [$like])->value('ideciv');
                if ($id !== null) {
                    return (int) $id;
                }
            }
        }

        return null;
    }

    private function resolveNaturalidadeIdmun(?string $naturalidade): ?int
    {
        $naturalidade = trim((string) $naturalidade);
        if ($naturalidade === '' || in_array(mb_strtoupper($naturalidade), ['BRASILEIRO', 'BRASILEIRA'], true)) {
            return null;
        }

        $uf = null;
        $nome = $naturalidade;

        if (preg_match('/(.+?)[\\-\\/]\\s*([A-Za-z]{2})\\s*$/u', $naturalidade, $m) === 1) {
            $nome = trim((string) $m[1]);
            $uf = strtoupper((string) $m[2]);
        }

        $q = LegacyCity::query();
        if ($uf) {
            $q->where('sigla_uf', $uf);
        }

        $id = $q->whereRaw(
            "translate(upper(nome),'ÅÁÀÃÂÄÉÈÊËÍÌÎÏÓÒÕÔÖÚÙÛÜÇÝÑ','AAAAAAEEEEIIIIOOOOOUUUUCYN') = translate(upper(?),'ÅÁÀÃÂÄÉÈÊËÍÌÎÏÓÒÕÔÖÚÙÛÜÇÝÑ','AAAAAAEEEEIIIIOOOOOUUUUCYN')",
            [$nome]
        )->value('idmun');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @return array{ddd: int, fone: int}|null
     */
    private function parseCelular(?string $celular): ?array
    {
        $digits = preg_replace('/\D/', '', (string) $celular);
        if ($digits === null || strlen($digits) < 10) {
            return null;
        }

        $ddd = (int) substr($digits, 0, 2);
        $fone = (int) substr($digits, 2);

        return ['ddd' => $ddd, 'fone' => $fone];
    }
}
