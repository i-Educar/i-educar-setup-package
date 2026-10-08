# Comandos Artisan — `buriti/i-educar-setup-package`

Referência completa dos comandos registrados pelo pacote: assinaturas, argumentos, opções, **slugs**, variações de uso, variáveis de ambiente e fluxos recomendados.

> Resumo rápido: [`COMANDOS.md`](COMANDOS.md) · Perfis municipais: [`PERFIS-MUNICIPAIS.md`](PERFIS-MUNICIPAIS.md)

---

## Visão geral

| Comando | Finalidade | Produção (`APP_ENV=production`) |
|---------|------------|----------------------------------|
| `ieducar:setup` | Setup nacional + municipal por slug | Bloqueado sem `--force-production` |
| `ieducar:infantil-padrao` | Troca padrão infantil + migra turmas do ano | Bloqueado sem `--force-production` |
| `ieducar:acessos` | Tipos de usuário + contas SME Apoio | Bloqueado sem `--force-production` |
| `ieducar:sequencia-enturmacao` | Só `sequencia_serie` (infantil/fundamental) | Bloqueado sem `--force-production` |
| `ieducar:cadastro-metadados` | Idades, Educacenso e vínculos em rede já em uso | Bloqueado sem `--force-production` |
| `ieducar:sequencia-enturmacao-revisar` | Sequência no curso adotado do padrão (MEC) | Bloqueado sem `--force-production` |
| `ieducar:ensino-medio` | Séries, vínculos, disciplinas e sequência do **Ensino Médio** | Bloqueado sem `--force-production` |
| `ieducar:continuidade-letiva` | Anos letivos, matrículas legadas, sequência e turmas (sem importar alunos) | Bloqueado sem `--force-production` |
| `ieducar:idades-referencia` | Idade esperada nas séries e etapa Educacenso nas turmas do ano vigente | Bloqueado sem `--force-production` |
| `ieducar:atividades-complementares-ef` | AC INEP no EF: preparação curso/regra e/ou turmas (não cria turmas) | Bloqueado sem `--force-production` |
| `ieducar:matriculas` | Matrículas/notas/faltas de **teste** | Sem bloqueio automático — **não use em produção real** |

Após instalar ou atualizar o pacote:

```bash
composer update buriti/i-educar-setup-package
composer dump-autoload -o
php artisan optimize:clear
```

---

## Slugs de perfil municipal (`cidade-uf`)

Argumento do `ieducar:setup` e do `ieducar:acessos`. Formato: **minúsculas**, palavras separadas por **hífen**, sufixo **UF** (`-ba`, `-pa`, etc.).

Definição em código: `iEducar\Packages\BuritiSetup\IeducarSetupProfiles`.

| Slug | Label | Seeders extras (após `SeederMaster`) | `ieducar:acessos` (contas) |
|------|--------|--------------------------------------|----------------------------|
| `default-br` | Padrão Brasil | — | — |
| `belem-pa` | Belém (PA) | `BelemPaSetupSeeder` | — |
| `fortaleza-ce` | Fortaleza (CE) | `FortalezaCeSetupSeeder` | — |
| `porto-alegre-rs` | Porto Alegre (RS) | `PortoAlegreRsSetupSeeder` | — |
| `itamari-ba` | Itamari (BA) | `ItamariBaSetupSeeder` | `ItamariBaSmeApoioUsersSeeder` |
| `itaparica-ba` | Itaparica (BA) | `ItaparicaBaSetupSeeder` | `ItaparicaBaSmeApoioUsersSeeder` |
| `formosa-do-rio-preto-ba` | Formosa do Rio Preto (BA) | `FormosaDoRioPretoBaSetupSeeder` | `FormosaDoRioPretoBaSmeApoioUsersSeeder` |
| `saubara-ba` | Saubara (BA) | `SaubaraBaSetupSeeder` | `SaubaraBaSmeApoioUsersSeeder` |
| `central-ba` | Central (BA) | `CentralBaSetupSeeder` | `CentralBaSmeApoioUsersSeeder` |
| `tanquinho-ba` | Tanquinho (BA) | `TanquinhoBaSetupSeeder` | `TanquinhoBaSmeApoioUsersSeeder` |
| `taperoa-ba` | Taperoá (BA) | `TaperoaBaSetupSeeder` | — |
| `jaguaripe-ba` | Jaguaripe (BA) | `JaguaripeBaSetupSeeder` | `JaguaripeBaSmeApoioUsersSeeder` |
| `amelia-rodrigues-ba` | Amélia Rodrigues (BA) | `AmeliaRodriguesBaSetupSeeder` | `AmeliaRodriguesBaSmeApoioUsersSeeder` |
| `milagres-ba` | Milagres (BA) | `MilagresBaSetupSeeder` | — |
| `muniz-ferreira-ba` | Muniz Ferreira (BA) | `MunizFerreiraBaSetupSeeder` | `MunizFerreiraBaSmeApoioUsersSeeder` |

Slug inválido: o comando lista todos os slugs de `IeducarSetupProfiles::slugs()` e retorna código **1**.

### Multi-tenant

Com `APP_MULTI_TENANT=true`, `ieducar:setup` e `ieducar:acessos` chamam `SetupTenantGuard` antes de qualquer seed:

| Conferência | Se falhar |
|-------------|-----------|
| `--database` ou `DB_CONNECTION` existe | Para: conexão desconhecida |
| Essa conexão está em `config/tenants.catalog` | Para: base sem vínculo de município |
| `slug` do catálogo (ou cidade + UF) é o argumento | Para: slug de outro município. `default-br` não exige essa igualdade |
| `pmieducar.instituicao` existe | Para: rode o migrate nesta conexão |
| Instituição já gravada é outro município | Para: não sobrescreve a rede. Cidade ainda genérica não bloqueia |
| `current_database()` é o `database` da conexão | Para: a conexão não abriu o banco configurado |

Os seeds saem com `--database` dessa conexão. A conexão padrão do processo também passa a ser ela, para o seed interno não cair no banco do `.env`.

```bash
DB_CONNECTION=sao_jose php artisan ieducar:setup sao-jose-sc --database=sao_jose
DB_CONNECTION=sao_jose php artisan ieducar:acessos sao-jose-sc --database=sao_jose
```

Sem multi-tenant, a conferência de catálogo não roda. O comando usa a conexão atual.

---

## Slugs de Educação Infantil (`--infantil`)

Usados em `ieducar:setup` e `ieducar:infantil-padrao`. Constantes: `EducacaoInfantilSetupPadrao`.

| Slug | Descrição |
|------|-----------|
| `bercario-g1-g5` | **Padrão** — 6 etapas com idade de referência (ver tabela abaixo); 800 h / 200 dias; sequência Berçário→G5 |
| `bncc-4-etapas` | Berçário I/II, Maternal, Pré-Escolar (arranjo do `ConfiguracaoEscolarSeeder`) |
| `grupos-5-creche-pre` | Alias legado → equivalente a `bercario-g1-g5` |

### Séries do padrão `bercario-g1-g5` (sequência de enturmação)

| Ordem | Série | Idade de referência | Educacenso |
|-------|--------|---------------------|------------|
| 1 | Berçário | 6 meses a 1 ano | Creche |
| 2 | G 1 | 1 ano | Creche |
| 3 | G 2 | 2 anos | Creche |
| 4 | G 3 | 3 anos | Creche |
| 5 | G 4 | 4 anos | Pré-escola |
| 6 | G 5 | 5 anos (concluinte) | Pré-escola |

Se `--infantil` for omitido, usa-se (nesta ordem):

1. Valor da opção na CLI
2. Variável `IEDUCAR_SETUP_INFANTIL_PADRAO` no `.env`
3. Padrão interno: `bercario-g1-g5`

Slug inválido: mensagem de erro + lista em `EducacaoInfantilSetupPadrao::slugsAceitos()`.

### Mapeamento de migração de séries/turmas

Ao migrar turmas (`ieducar:infantil-padrao` ou desativação no setup), nomes antigos são reconhecidos, inclusive nomenclatura Educacenso comum:

| Nome legado / BNCC | → `bercario-g1-g5` |
|--------------------|-------------------|
| Berçário I | Berçário |
| Berçário II | G 1 |
| Maternal | G 3 |
| Pré-Escolar / Pré-escola | G 5 |
| Grupo I / G I / G1 | Berçário / G 1 (conforme etapa) |
| Grupo II / G II / G2 | G 1 |
| Grupo III / G III / G3 | G 2 |
| Grupo 4 / G4 | G 4 |
| Grupo 5 / G5 | G 5 |
| Creche (0 a 3 anos) | Berçário / G1 / G2 (por `etapa_curso`) |
| Pré-escola (4 e 5 anos) | G4 ou G5 (por `etapa_curso`) |

| `bercario-g1-g5` | → BNCC (`bncc-4-etapas`) |
|------------------|-------------------------|
| Berçário | Berçário I |
| G1 | Berçário II |
| G2 / G3 | Maternal |
| G4 / G5 | Pré-Escolar |

**Aviso no setup:** se uma série do padrão antigo ainda tiver **turmas ativas**, ela não é desativada até as enturmações serem migradas. Use `ieducar:infantil-padrao` antes de repetir o setup.

---

## Variáveis de ambiente (`.env`)

| Variável | Comandos afetados | Uso |
|----------|-------------------|-----|
| `IEDUCAR_SETUP_INFANTIL_PADRAO` | `ieducar:setup`, `ieducar:infantil-padrao` | Padrão infantil quando `--infantil` não é passado |
| `IEDUCAR_SETUP_INSTITUICAO_ID` | Setup/migração infantil | Força `cod_instituicao` (senão usa todas as instituições da base) |
| `IEDUCAR_SAUBARA_ANO_LETIVO_TRIMESTRES` | `SaubaraBaSetupSeeder` | Ano dos trimestres S/A/T/I (ex.: `2026`) |

---

## `ieducar:setup`

Configura o i-Educar por **perfil municipal**.

### Pipeline

1. **`SeederMaster`** (projeto hospedeiro), salvo `--skip-master`.
2. **`SetupCadastroComumService`** (pós-master): padrão infantil (`--infantil`), metadados (infantil + fundamental), revisão de sequência MEC **só infantil e fundamental**, e `GerarSequenciaEnturmacaoCursosSeeder`. No **`ConfiguracaoEscolarSeeder`**, o **Ensino Médio** fica apenas como **curso** (sem séries, vínculos escola-série nem sequência); use `ieducar:ensino-medio` quando a rede for ofertar o médio.
3. **Seeders municipais** do slug, na ordem de `extra_seeders`.
4. Relatório final (contagens) + log no canal `daily`.
5. **Auditoria** (`CursosFluxoAuditoriaService` com correção) e **`tipo_boletim`** nas turmas sem modelo (`TipoBoletimTurmasService`), salvo `--skip-auditoria` / `--skip-tipo-boletim`.

Perfis com `MunicipalSetupSupport` repetem o passo 2 após `ConfiguracaoEscolarSeeder` / AEE (com ano letivo municipal quando informado).

### Assinatura

```text
php artisan ieducar:setup {cidade-uf=default-br}
    {--skip-master}
    {--infantil=}
    {--force-production}
```

### Argumentos

| Nome | Padrão | Descrição |
|------|--------|-----------|
| `cidade-uf` | `default-br` | Slug do perfil (tabela acima) |

### Opções

| Opção | Efeito |
|-------|--------|
| `--skip-master` | Não roda `SeederMaster` nem cadastro comum pós-master; só seeders municipais |
| `--infantil=` | `bercario-g1-g5` ou `bncc-4-etapas` |
| `--skip-auditoria` | Não executa auditoria de cursos ao final |
| `--skip-tipo-boletim` | Não define `tipo_boletim` nas turmas ao final |
| `--auditoria-sem-corrigir` | Auditoria final só relata (sem correção automática) |
| `--dry-run` | Simula auditoria e tipo_boletim sem gravar |
| `--ano=` | Ano letivo para auditoria e tipo_boletim (padrão: ano corrente) |
| `--force-production` | Permite execução com `APP_ENV=production` |

### Códigos de saída

| Código | Situação |
|--------|----------|
| `0` | Sucesso (ou nada a executar com `--skip-master` sem extras) |
| `1` | Perfil desconhecido, erro no seed ou padrão infantil inválido |

### Exemplos

```bash
# Nacional apenas
php artisan ieducar:setup
php artisan ieducar:setup default-br

# Município com infantil explícita
php artisan ieducar:setup saubara-ba --infantil=bercario-g1-g5

# Só rotinas municipais (base já seedada)
php artisan ieducar:setup central-ba --skip-master

# Produção
php artisan ieducar:setup saubara-ba --force-production
```

### Fluxo recomendado — rede já em uso (ex.: Saubara)

Quando existem séries antigas («Creche (0 a 3 anos)», «Pré-escola (4 e 5 anos)») com turmas ativas:

```bash
# 1) Migrar turmas do ano antes de desativar séries antigas
php artisan ieducar:infantil-padrao --infantil=bercario-g1-g5 --ano=2026 --dry-run
php artisan ieducar:infantil-padrao --infantil=bercario-g1-g5 --ano=2026 --force-production

# 2) Setup municipal completo
php artisan ieducar:setup saubara-ba --force-production
```

---

## `ieducar:infantil-padrao`

Troca o padrão de Educação Infantil **sem** refazer todo o `ieducar:setup`.

### Assinatura

```text
php artisan ieducar:infantil-padrao
    {--infantil=bercario-g1-g5}
    {--ano=}
    {--dry-run}
    {--apenas-turmas}
    {--force-production}
```

### Opções

| Opção | Padrão | Descrição |
|-------|--------|-----------|
| `--infantil` | `bercario-g1-g5` | Padrão alvo (`grupos-5-creche-pre` aceito como alias) |
| `--ano` | Ano corrente | Ano letivo das turmas a migrar |
| `--dry-run` | — | Simula; não grava séries/vínculos (lista alterações) |
| `--apenas-turmas` | — | Só migra turmas; não reconfigura séries/vínculos antes |
| `--force-production` | — | Libera em produção |

### Comportamento

1. Reconfigura curso, séries, sequência e vínculos escola/série/disciplina (exceto `--apenas-turmas` / `--dry-run`). **Não** desativa séries legadas nesta etapa.
2. Migra turmas **ativas** de Educação Infantil **somente no `--ano`** informado (anos fechados/anteriores não são alterados).
3. Conflito: se já existir turma vazia na série destino, ela é desativada e a turma de origem é migrada; origem vazia é desativada; se ambas tiverem matrículas, aviso.
4. Desativa séries do padrão antigo verificando turmas ativas **apenas no `--ano`** (turmas de anos encerrados não impedem desativação da série).
5. Atualiza sequência de enturmação. **Não cria turmas** — na rede, turmas automáticas vêm só do **AEE** (`AeeSeeder` / `MunicipalAeeGeralSeeder`).

### Exemplos

```bash
php artisan ieducar:infantil-padrao --dry-run --ano=2026
php artisan ieducar:infantil-padrao --infantil=bncc-4-etapas --ano=2026
php artisan ieducar:infantil-padrao --apenas-turmas --ano=2026
php artisan ieducar:infantil-padrao --force-production --ano=2026
```

---

## `ieducar:acessos`

Cria/atualiza **tipos de usuário municipais** e contas SME Apoio **sem** `SeederMaster` nem demais rotinas de setup.

### Assinatura

```text
php artisan ieducar:acessos {cidade-uf}
    {--with-perfis}
    {--force-production}
```

### Argumentos

| Nome | Descrição |
|------|-----------|
| `cidade-uf` | Slug obrigatório |

### Opções

| Opção | Descrição |
|-------|-----------|
| `--with-perfis` | **Legado** — mantido por compatibilidade; `PerfisUsuariosMunicipioSeeder` **sempre** roda antes dos seeders de contas |
| `--force-production` | Libera em produção |

### Comportamento

1. `PerfisUsuariosMunicipioSeeder` (app).
2. Seeder de usuários do slug (tabela acima), se existir.
3. Perfis sem seeder de contas: apenas tipos de usuário; aviso e saída **0**.

### Exemplos

```bash
php artisan ieducar:acessos saubara-ba
php artisan ieducar:acessos muniz-ferreira-ba --force-production
```

---

## `ieducar:sequencia-enturmacao`

Executa apenas `GerarSequenciaEnturmacaoCursosSeeder` (útil após turmas do ano anterior existirem).

### Assinatura

```text
php artisan ieducar:sequencia-enturmacao {--ano=} {--force-production}
```

| Opção | Descrição |
|-------|-----------|
| `--ano` | Ano vigente (padrão: corrente); referência = ano − 1 |
| `--force-production` | Libera em produção |

```bash
php artisan ieducar:sequencia-enturmacao
php artisan ieducar:sequencia-enturmacao --ano=2026 --force-production
```

---

## `ieducar:cadastro-metadados`

Preenche metadados em redes **já em funcionamento**: idades de referência nas séries (distorção idade-série), etapa Educacenso, carga/dias letivos, `padrao_ano_escolar` nos cursos, vínculos `escola_curso` / `escola_serie` / ano letivo da escola e `etapa_educacenso` nas turmas do ano informado.

Por padrão também executa o configurador infantil (séries do padrão, **sem** desativar legadas nem criar turmas). Use `--sem-infantil` para apenas enriquecer o que já existe.

### Assinatura

```text
php artisan ieducar:cadastro-metadados
    {--infantil=bercario-g1-g5}
    {--ano=}
    {--sem-infantil}
    {--dry-run}
    {--force-production}
```

| Opção | Descrição |
|-------|-----------|
| `--infantil` | Slug do padrão infantil (ou `IEDUCAR_SETUP_INFANTIL_PADRAO`) |
| `--ano` | Ano letivo de referência (padrão: corrente) |
| `--sem-infantil` | Não reconfigura infantil; só metadados em séries/turmas existentes |
| `--dry-run` | Simula sem gravar |
| `--force-production` | Libera em produção |

### Exemplos

```bash
php artisan ieducar:cadastro-metadados --dry-run
php artisan ieducar:cadastro-metadados --ano=2026 --force-production
php artisan ieducar:cadastro-metadados --sem-infantil --ano=2026 --force-production
```

---

## `ieducar:sequencia-enturmacao-revisar`

Revisa `pmieducar.sequencia_serie` nos **cursos adotados** do padrão setup, unificando cadastros equivalentes no MEC (ex.: dois «Ensino Fundamental» → o curso canônico). A ordem das séries segue o catálogo BNCC/infantil (`EducacaoInfantilDefinicoes`, `CursosBnccMetadados`), com fallback por `etapa_curso` e mapeamento de nomes legados (G1 → G 1, etc.).

Diferente de `ieducar:sequencia-enturmacao`, que só gera sequência para cursos com turmas no **ano anterior**.

### Assinatura

```text
php artisan ieducar:sequencia-enturmacao-revisar
    {--infantil=bercario-g1-g5}
    {--dry-run}
    {--force-production}
```

### Fluxo recomendado (cidade em produção)

1. `ieducar:cadastro-metadados` (com `--dry-run` antes, se preferir)
2. `ieducar:sequencia-enturmacao-revisar`
3. Se ainda houver lacunas por turmas do ano anterior: `ieducar:sequencia-enturmacao --ano=<vigente>`

```bash
php artisan ieducar:cadastro-metadados --ano=2026 --dry-run
php artisan ieducar:cadastro-metadados --ano=2026 --force-production
php artisan ieducar:sequencia-enturmacao-revisar --force-production
```

---

## `ieducar:ensino-medio`

Complementa o **Ensino Médio** quando a rede passar a ofertá-lo. No `ieducar:setup`, o médio é criado **somente como curso** (vínculo escola-curso); este comando executa o restante:

1. `ConfiguracaoEscolarSeeder::complementarEnsinoMedio()` — séries 1º–3º ano, regras de avaliação por ano, `escola_serie`, disciplinas BNCC e sequência `serie_origem → serie_destino` na instituição.
2. Metadados (`idade_*`, Educacenso) só para séries do curso médio.
3. Revisão de sequência MEC só para o grupo Ensino Médio (salvo `--sem-sequencia`).

### Assinatura

```text
php artisan ieducar:ensino-medio
    {--infantil=bercario-g1-g5}
    {--ano=}
    {--sem-sequencia}
    {--dry-run}
    {--force-production}
```

| Opção | Descrição |
|-------|-----------|
| `--ano` | Ano letivo para vínculos escola/série (padrão: ano corrente) |
| `--sem-sequencia` | Não chama `SequenciaEnturmacaoRevisorService` para o médio |
| `--dry-run` | Simula metadados/sequência; **não** executa o complemento do seeder escolar |

```bash
php artisan ieducar:ensino-medio --dry-run
php artisan ieducar:ensino-medio --ano=2026 --force-production
```

---

## `ieducar:continuidade-letiva`

Prepara redes que migraram padrão de séries (ex.: infantil Berçário+G) para matricular no **ano vigente** após Censo/anos anteriores.

1. Garante anos letivos nas escolas e nos vínculos `escola_curso` / `escola_serie`.
2. Encerra matrículas **aprovadas** dos anos anteriores ao vigente.
3. Realinha `ref_ref_cod_serie` de matrículas legadas ao padrão atual.
4. Revisa sequência de enturmação (infantil + fundamental).
5. Gera turmas (`GerarTurmasSeeder`) para anos vigente e anterior (opcional).
6. Aplica idades/Educacenso (`ieducar:idades-referencia` internamente) **após** gerar turmas.

### Assinatura

```text
php artisan ieducar:continuidade-letiva
    {--ano-vigente=2026}
    {--anos=2024,2025,2026}
    {--infantil=}
    {--sem-turmas}
    {--dry-run}
    {--force-production}
```

```bash
php artisan ieducar:continuidade-letiva --ano-vigente=2026 --anos=2024,2025,2026 --force-production
```

---

## `ieducar:idades-referencia`

Preenche **idade inicial/final/ideal** em `pmieducar.serie` e **etapa Educacenso** nas turmas ativas do ano informado. Não cria turmas.

```text
php artisan ieducar:idades-referencia
    {--infantil=}
    {--ano=}
    {--dry-run}
    {--force-production}
```

| Opção | Descrição |
|-------|-----------|
| `--ano` | Ano vigente (padrão: `IEDUCAR_ANO_VIGENTE` ou ano corrente) |
| `--infantil` | Padrão infantil para resolver metadados de séries G/Berçário |

```bash
php artisan ieducar:idades-referencia --ano=2026 --force-production
```

---

## `ieducar:atividades-complementares-ef`

Política INEP de **atividades complementares** no Ensino Fundamental (hoje com dados de **Amélia Rodrigues** via `--perfil=amelia-rodrigues-ba`).

### Duas etapas (sem criar turmas na preparação)

| Etapa | O que faz | Quando no setup Amélia |
|-------|-----------|-------------------------|
| **Preparação** | Curso EF, `escola_curso`, `escola_serie`, `modules.regra_avaliacao_serie_ano` nos anos configurados | **Antes** da continuidade letiva (`AmeliaRodriguesBaAtividadesComplementaresPreparacaoSeeder`) |
| **Turmas** | `tipo_atendimento` escolarização + AC; códigos INEP 31016 + 31001 (+ Artes/Esporte por escola) | **Depois** de existirem turmas EF (`AmeliaRodriguesBaAtividadesComplementaresFundamentalSeeder`) |

Obrigatórias na rede: **31016** (Linguagens) e **31001** (Matemática). Artes e Esportes: catálogo INEP em `AmeliaRodriguesBaAtividadesComplementaresFundamentalData::atividadesFlexiveisPorEscola()`.

### Assinatura

```text
php artisan ieducar:atividades-complementares-ef
    {--perfil=amelia-rodrigues-ba}
    {--apenas-preparacao}
    {--apenas-turmas}
    {--anos=2025,2026}
    {--dry-run}
    {--force-production}
```

| Opção | Descrição |
|-------|-----------|
| `--apenas-preparacao` | Só curso/vínculos/regra — **sem** alterar turmas |
| `--apenas-turmas` | Só turmas EF existentes (correção em produção) |
| *(nenhuma das duas)* | Preparação + turmas (padrão do comando) |
| `--anos` | Padrão Amélia: `2025,2026` (`ANOS_ATIVIDADES_COMPLEMENTARES_EF`) |

### Produção (rede já em funcionamento)

```bash
# 1) Garantir curso EF e regra por série/ano (antes ou sem turmas)
php artisan ieducar:atividades-complementares-ef --apenas-preparacao --force-production

# 2) Após turmas EF existirem — gravar INEP e tipo de atendimento
php artisan ieducar:atividades-complementares-ef --apenas-turmas --anos=2025,2026 --force-production

# Ou as duas etapas de uma vez
php artisan ieducar:atividades-complementares-ef --force-production
```

Seeders isolados:

```bash
php artisan db:seed --class="iEducar\Packages\BuritiSetup\Database\Seeders\Setup\AmeliaRodriguesBaAtividadesComplementaresPreparacaoSeeder" --force
php artisan db:seed --class="iEducar\Packages\BuritiSetup\Database\Seeders\Setup\AmeliaRodriguesBaAtividadesComplementaresFundamentalSeeder" --force
```

---

## `ieducar:matriculas`

Gera **dados fictícios** para homologação: alunos, enturmações, notas e faltas.

### Assinatura

```text
php artisan ieducar:matriculas {--por-turma=10} {--force}
```

| Opção | Padrão | Descrição |
|-------|--------|-----------|
| `--por-turma` | `10` | Máximo de novas matrículas por turma (**1–50**) |
| `--force` | desligado | Processa mesmo se já houver matrículas ativas na escola/ano |

### Escopo

Por padrão: anos letivos **em andamento** (`andamento` + `ativo`) **sem** matrícula ativa na escola/ano.

### Códigos de saída

| Código | Situação |
|--------|----------|
| `0` | Concluído ou nada a processar |
| `1` | `--por-turma` fora de 1–50 |

```bash
php artisan ieducar:matriculas --por-turma=5
php artisan ieducar:matriculas --por-turma=15 --force
```

> **Não** use em base de produção com dados oficiais.

---

## Solução de problemas

### `column "ref_usuario_cad" of relation "escola_serie_disciplina" does not exist`

**Causa:** versão antiga do pacote gravava `ref_usuario_cad` / `data_cadastro` em `pmieducar.escola_serie_disciplina`; essas colunas **não existem** no schema atual.

**Correção:** atualize para **1.2.0+** do pacote (`EscolaSerieDisciplinaVinculo`, alinhado ao `ConfiguracaoEscolarSeeder` do core) e rode novamente o setup ou `ieducar:infantil-padrao`.

### «Série … mantida ativa: N turma(s) ativa(s). Migre enturmações antes de desativar.»

**Causa:** série do padrão anterior ainda vinculada a turmas ativas.

**Correção:** `ieducar:infantil-padrao --ano=<ano>` (com `--dry-run` antes, se preferir), depois `ieducar:setup`.

### `Class "Portabilis_Model_Report_TipoBoletim" not found`

Atualize o pacote (**1.1.6+**), `composer dump-autoload -o` e `php artisan optimize:clear`. O pacote registra shim em `src/Legacy/compat/`.

---

## Matriz rápida: qual comando usar?

| Objetivo | Comando |
|---------|---------|
| Primeira implantação / reconfiguração completa | `ieducar:setup <slug>` |
| Só usuários SME / perfis | `ieducar:acessos <slug>` |
| Trocar 5 grupos ↔ BNCC com turmas em uso | `ieducar:infantil-padrao` |
| Só sequência de enturmação | `ieducar:sequencia-enturmacao` |
| Rede em uso: idades, Educacenso, vínculos | `ieducar:cadastro-metadados` ou `ieducar:idades-referencia` (ano vigente) |
| Sequência alinhada ao padrão setup / MEC | `ieducar:sequencia-enturmacao-revisar` |
| Continuidade Censo → matrícula no ano vigente | `ieducar:continuidade-letiva` |
| AC INEP no EF (curso/regra, depois turmas) | `ieducar:atividades-complementares-ef` |
| Popular ambiente de teste | `ieducar:matriculas` |

---

## Registro no Laravel

Provider: `iEducar\Packages\BuritiSetup\BuritiSetupServiceProvider`  
Classes: `src/Console/Commands/Ieducar*.php`
