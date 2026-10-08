# Referência dos comandos

> **Documentação completa** (todos os comandos, slugs, opções, fluxos e troubleshooting): [`COMANDOS-ARTISAN.md`](COMANDOS-ARTISAN.md)

## `ieducar:setup`

Configura o i-Educar em duas etapas lógicas:

1. Executa sempre **`Database\Seeders\SeederMaster`** do projeto hospedeiro (cadastros nacionais, calendário, benefícios, etc.).
2. Em seguida, aplica cadastro comum (infantil, metadados infantil/fundamental, sequência MEC sem médio). O **Ensino Médio** no seeder escolar fica só como **curso**; séries e sequência do médio: `ieducar:ensino-medio`.
3. Se o argumento `cidade-uf` tiver seeders extras definidos em `IeducarSetupProfiles`, executa cada classe na ordem.

### Assinatura

```text
php artisan ieducar:setup {cidade-uf=default-br} {--skip-master} {--infantil=} {--force-production}
```

### Argumento

- `cidade-uf` (padrão: `default-br`): slug do perfil (minúsculas, hífen). Lista em [`PERFIS-MUNICIPAIS.md`](PERFIS-MUNICIPAIS.md).

### Opção `--infantil`

Define o padrão de **Educação Infantil** nos seeders municipais que usam o pipeline padrão (`MunicipalSetupSupport`). Se omitida, vale **`bercario-g1-g5`**.

| Slug | Descrição |
|------|-----------|
| `bercario-g1-g5` | **Padrão** — Berçário + G 1–G 5 (números naturais, sem romanos); 800 h / 200 dias; sequência Berçário→G 5 |
| `bncc-4-etapas` | Berçário I/II, Maternal, Pré-Escolar (arranho anterior do ConfiguracaoEscolarSeeder) |
| `grupos-5-creche-pre` | Alias legado → mesmo que `bercario-g1-g5` |

Alternativa no `.env`: `IEDUCAR_SETUP_INFANTIL_PADRAO=bncc-4-etapas`

### Comportamento

- Slug inválido: o comando termina com código **1** e lista os slugs disponíveis.
- Com `APP_MULTI_TENANT=true`, o slug precisa ser o da conexão atual (`slug` do catálogo, ou cidade + UF). Base de outro município, conexão fora do catálogo ou banco ainda sem `pmieducar.instituicao` interrompem o comando antes do seed. Use `DB_CONNECTION` e `--database` iguais. `default-br` só exige que a conexão esteja no catálogo.
- Em `APP_ENV=production`, o comando **recusa** por padrão. Use `--force-production` apenas se você tem certeza do impacto no banco.
- Ao final, exibe um resumo (contagens de escolas, cursos, séries/turmas por modalidade) e grava logs no canal `daily`, se configurado.

### Exemplos

```bash
php artisan ieducar:setup
php artisan ieducar:setup default-br
php artisan ieducar:setup saubara-ba
php artisan ieducar:setup saubara-ba --infantil=bncc-4-etapas
php artisan ieducar:setup central-ba --infantil=bercario-g1-g5
```

---

## `ieducar:infantil-padrao`

Troca o padrão de **Educação Infantil** em ambiente já configurado e **migra as turmas ativas** do ano informado para as séries do padrão escolhido.

Útil quando a rede já rodou o setup com um padrão e precisa mudar para o outro **sem refazer todo o `ieducar:setup`**.

### Assinatura

```text
php artisan ieducar:infantil-padrao {--infantil=bercario-g1-g5} {--ano=} {--dry-run} {--apenas-turmas} {--force-production}
```

### Opções

| Opção | Descrição |
|-------|-----------|
| `--infantil` | `bercario-g1-g5` (padrão se omitido) ou `bncc-4-etapas` |
| `--ano` | Ano letivo das turmas a migrar (padrão: ano corrente) |
| `--dry-run` | Simula migração de turmas (lista alterações; não grava séries) |
| `--apenas-turmas` | Não reconfigura séries/vínculos; só migra turmas do ano |
| `--force-production` | Permite em produção |

### O que o comando faz

1. Reconfigura curso/séries, sequência de enturmação e vínculos escola/série/disciplinas (salvo `--apenas-turmas` ou `--dry-run`).
2. Para cada turma **ativa** de Educação Infantil no `--ano`, altera `ref_ref_cod_serie`, nome/sigla e componentes (mapeamento por etapa).
3. Se já existir turma na série destino na mesma escola: desativa a turma origem **sem matrículas**; com matrículas, avisa conflito.
4. Gera turmas faltantes no ano (`GerarTurmasSeeder`) e atualiza sequência de enturmação.

### Mapeamento de turmas (resumo)

| De (BNCC) | Para (`bercario-g1-g5`) |
|-----------|-------------------------|
| Berçário I → Berçário | Berçário II → G1 | Maternal → G3 | Pré-Escolar → G5 |

| De (`bercario-g1-g5` / grupos legados) | Para (BNCC) |
|----------------------------------------|-------------|
| Berçário → Berçário I | G1 → Berçário II | G2/G3 → Maternal | G4/G5 → Pré-Escolar |
| Grupo I–III → Berçário I/II/Maternal | Grupo 4/5 → Pré-Escolar |

### Exemplos

```bash
# Adotar 5 grupos e migrar turmas de 2026
php artisan ieducar:infantil-padrao --infantil=bercario-g1-g5 --ano=2026

# Voltar ao BNCC de 4 etapas
php artisan ieducar:infantil-padrao --infantil=bncc-4-etapas

# Simular
php artisan ieducar:infantil-padrao --dry-run --ano=2026
```

---

## `ieducar:ensino-medio`

Complementa séries, vínculos escola-série, disciplinas BNCC, metadados e sequência de enturmação do **Ensino Médio** (após o setup ter criado só o curso).

```bash
php artisan ieducar:ensino-medio
php artisan ieducar:ensino-medio --ano=2026 --force-production
```

Detalhes: [`COMANDOS-ARTISAN.md`](COMANDOS-ARTISAN.md#ieducarensino-medio).

---

## `ieducar:atividades-complementares-ef`

Atividades complementares INEP no Ensino Fundamental (Amélia Rodrigues: `--perfil=amelia-rodrigues-ba`).

```bash
# Só preparação (curso + regra por série/ano) — sem turmas
php artisan ieducar:atividades-complementares-ef --apenas-preparacao --force-production

# Só turmas já existentes
php artisan ieducar:atividades-complementares-ef --apenas-turmas --anos=2025,2026 --force-production
```

Detalhes: [`COMANDOS-ARTISAN.md`](COMANDOS-ARTISAN.md#ieducaratividades-complementares-ef).

---

## `ieducar:idades-referencia`

Idade esperada nas séries e etapa Educacenso nas turmas do ano vigente.

```bash
php artisan ieducar:idades-referencia --ano=2026 --force-production
```

---

## `ieducar:continuidade-letiva`

Continuidade letiva (Censo/anos anteriores → matrícula no ano vigente).

```bash
php artisan ieducar:continuidade-letiva --ano-vigente=2026 --anos=2024,2025,2026 --force-production
```

---

## `ieducar:matriculas`

Cria **matrículas fictícias** para testes: alunos, enturmações, notas por componente/etapa e faltas (geral ou por disciplina, conforme regra da turma).

### Assinatura (`ieducar:matriculas`)

```text
php artisan ieducar:matriculas {--por-turma=10} {--force}
```

### Opções

- `--por-turma` (padrão: `10`): quantidade máxima de novas matrículas **por turma** (entre **1** e **50**). Respeita vagas (`max_aluno`).
- `--force` (padrão: desligado): se informado, processa anos letivos **mesmo** quando já existem matrículas ativas na escola/ano.

### Escopo

Por padrão, considera apenas **anos letivos em andamento** (`andamento` + `ativo`) em que **não há** matrícula ativa para aquela escola/ano — evita duplicar carga em ambientes já populados.

### Código de saída

- **0** — concluído ou nada a processar (com aviso).
- **1** — `--por-turma` fora do intervalo 1–50.

### Exemplos (`ieducar:matriculas`)

```bash
php artisan ieducar:matriculas
php artisan ieducar:matriculas --por-turma=5
php artisan ieducar:matriculas --por-turma=15 --force
```

> **Atenção:** dados gerados são para **homologação/laboratório**. Não use como substituto de dados oficiais em produção.

---

## `ieducar:sequencia-enturmacao`

Roda apenas a rotina de **sequência de enturmação** (infantil/fundamental), garantindo a tabela `pmieducar.sequencia_serie` com base nas turmas do ano anterior e nos cursos disponíveis no ano vigente.

### Assinatura (`ieducar:sequencia-enturmacao`)

```text
php artisan ieducar:sequencia-enturmacao {--ano=} {--force-production}
```

### Opções (`ieducar:sequencia-enturmacao`)

- `--ano` (padrão: ano corrente): ano vigente; a referência é automaticamente \(ano - 1\).
- `--force-production` (padrão: desligado): em `APP_ENV=production`, libera a execução apenas quando informado.

### Exemplos (`ieducar:sequencia-enturmacao`)

```bash
# Ano corrente (referência: ano anterior)
php artisan ieducar:sequencia-enturmacao

# Ano específico
php artisan ieducar:sequencia-enturmacao --ano=2026

# Produção (somente com liberação explícita)
php artisan ieducar:sequencia-enturmacao --ano=2026 --force-production
```

---

## `ieducar:acessos`

Gera **somente os acessos (usuários)** definidos para um perfil municipal, sem executar o `SeederMaster` e sem aplicar outras rotinas de setup.
É indicado para ambientes **já em funcionamento** onde você quer apenas criar/atualizar os logins (ex.: equipe SME-Apoio), mantendo o restante do banco intacto.

### Assinatura

```text
php artisan ieducar:acessos {cidade-uf} {--with-perfis} {--force-production}
```

### Argumento

- `cidade-uf`: slug do perfil (minúsculas, hífen). Lista em [`PERFIS-MUNICIPAIS.md`](PERFIS-MUNICIPAIS.md).

### Opções

- `--with-perfis` (legado): mantido por compatibilidade; `PerfisUsuariosMunicipioSeeder` **sempre** roda antes dos seeders de contas.
- `--force-production` (padrão: desligado): em `APP_ENV=production`, libera a execução apenas quando informado.

### Exemplos

```bash
# Central/BA (apenas acessos)
php artisan ieducar:acessos central-ba

# Saubara/BA (garantindo perfis antes)
php artisan ieducar:acessos saubara-ba --with-perfis
```
