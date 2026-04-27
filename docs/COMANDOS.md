# Referência dos comandos

## `ieducar:setup`

Configura o i-Educar em duas etapas lógicas:

1. Executa sempre **`Database\Seeders\SeederMaster`** do projeto hospedeiro (cadastros nacionais, calendário, benefícios, etc.).
2. Em seguida, garante a **sequência de enturmação (infantil/fundamental)** em `pmieducar.sequencia_serie` para cursos disponíveis no ano vigente, tomando como referência os cursos presentes nas turmas do ano anterior.
3. Se o argumento `cidade-uf` tiver seeders extras definidos em `IeducarSetupProfiles`, executa cada classe na ordem.

### Assinatura

```text
php artisan ieducar:setup {cidade-uf=default-br} {--skip-master} {--force-production}
```

### Argumento

| Nome        | Padrão       | Descrição                                                                                      |
| ----------- | ------------ | ---------------------------------------------------------------------------------------------- |
| `cidade-uf` | `default-br` | Slug do perfil (minúsculas, hífen). Lista em [`PERFIS-MUNICIPAIS.md`](PERFIS-MUNICIPAIS.md).  |

### Comportamento

- Slug inválido: o comando termina com código **1** e lista os slugs disponíveis.
- Em `APP_ENV=production`, o comando **recusa** por padrão. Use `--force-production` apenas se você tem certeza do impacto no banco.
- Ao final, exibe um resumo (contagens de escolas, cursos, séries/turmas por modalidade) e grava logs no canal `daily`, se configurado.

### Exemplos

```bash
php artisan ieducar:setup
php artisan ieducar:setup default-br
php artisan ieducar:setup formosa-do-rio-preto-ba
```

---

## `ieducar:matriculas`

Cria **matrículas fictícias** para testes: alunos, enturmações, notas por componente/etapa e faltas (geral ou por disciplina, conforme regra da turma).

### Assinatura (`ieducar:matriculas`)

```text
php artisan ieducar:matriculas {--por-turma=10} {--force}
```

### Opções

| Opção          | Padrão    | Descrição                                                                                                   |
| -------------  | --------- | ----------------------------------------------------------------------------------------------------------- |
| `--por-turma`  | `10`      | Quantidade máxima de novas matrículas **por turma** (entre **1** e **50**). Respeita vagas (`max_aluno`).  |
| `--force`      | desligado | Se informado, processa anos letivos **mesmo** quando já existem matrículas ativas na escola/ano.           |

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
